<?php
declare(strict_types=1);
require_once __DIR__.'/mail.php';
require_once __DIR__.'/gateway-config.php';

function vora_monnify_value(string $environment, string $configKey, string $default = ''): string {
    if (str_starts_with($configKey, 'bachs_') || str_starts_with($configKey, 'monnify_')) {
        $gatewayConfig = vora_gateway_config();
        if (array_key_exists($configKey, $gatewayConfig)) return (string)$gatewayConfig[$configKey];
    }
    $value = getenv($environment);
    return (string)($value !== false && $value !== '' ? $value : (vora_config()[$configKey] ?? $default));
}
function vora_monnify_enabled(): bool {
    return filter_var(vora_monnify_value('MONNIFY_ENABLED', 'monnify_enabled', 'false'), FILTER_VALIDATE_BOOLEAN);
}
function vora_monnify_settings(): array {
    $mode = strtolower(vora_monnify_value('MONNIFY_MODE', 'monnify_mode', 'sandbox'));
    $apiKey = vora_monnify_value('MONNIFY_API_KEY', 'monnify_api_key');
    $secretKey = vora_monnify_value('MONNIFY_SECRET_KEY', 'monnify_secret_key');
    $contractCode = vora_monnify_value('MONNIFY_CONTRACT_CODE', 'monnify_contract_code');
    if (!in_array($mode, ['sandbox','live'], true) || $apiKey === '' || $secretKey === '' || $contractCode === '' || preg_match('/[\r\n]/', $apiKey.$secretKey.$contractCode)) throw new RuntimeException('Monnify is not configured.');
    return ['mode'=>$mode, 'api_key'=>$apiKey, 'secret_key'=>$secretKey, 'contract_code'=>$contractCode, 'base'=>$mode === 'live' ? 'https://api.monnify.com' : 'https://sandbox.monnify.com'];
}
function vora_monnify_redirect_url(array $settings): string {
    $url = vora_app_url();
    if ($settings['mode'] === 'live' && strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') throw new RuntimeException('Live Monnify checkout requires an HTTPS APP_URL.');
    return $url.'/checkout/return';
}
function vora_monnify_http(array $settings, string $path, string $method, ?array $body, string $authorization): array {
    $headers = ['Accept: application/json', 'Authorization: '.$authorization];
    $content = '';
    if ($body !== null) { $headers[] = 'Content-Type: application/json'; $content = json_encode($body, JSON_THROW_ON_ERROR); }
    $context = stream_context_create(['http'=>['method'=>$method, 'header'=>implode("\r\n", $headers), 'content'=>$content, 'timeout'=>15, 'ignore_errors'=>true, 'follow_location'=>0], 'ssl'=>['verify_peer'=>true, 'verify_peer_name'=>true]]);
    $raw = @file_get_contents($settings['base'].$path, false, $context);
    $headersReceived = $http_response_header ?? [];
    preg_match('/\s(\d{3})\s/', $headersReceived[0] ?? '', $matches);
    $status = (int)($matches[1] ?? 0);
    if ($raw === false || $status < 200 || $status >= 300) throw new RuntimeException('Monnify request failed (HTTP '.$status.').');
    $data = json_decode($raw, true);
    if (!is_array($data) || ($data['requestSuccessful'] ?? false) !== true || !is_array($data['responseBody'] ?? null)) throw new RuntimeException('Monnify returned an unsuccessful response.');
    return $data['responseBody'];
}
function vora_monnify_auth(array $settings, ?callable $transport = null): string {
    $transport ??= 'vora_monnify_http';
    $login = $transport($settings, '/api/v1/auth/login', 'POST', null, 'Basic '.base64_encode($settings['api_key'].':'.$settings['secret_key']));
    $token = $login['accessToken'] ?? null;
    if (!is_string($token) || $token === '' || preg_match('/[\r\n]/', $token)) throw new RuntimeException('Monnify authentication failed.');
    return $token;
}
function vora_monnify_request(array $settings, string $path, string $method, ?array $body = null, ?callable $transport = null): array {
    $transport ??= 'vora_monnify_http';
    $token = vora_monnify_auth($settings, $transport);
    return $transport($settings, $path, $method, $body, 'Bearer '.$token);
}
function vora_payment_amount(mixed $value): ?int {
    if (is_float($value)) $value = sprintf('%.2F', $value);
    elseif (is_int($value)) $value = (string)$value;
    if (!is_string($value) || !preg_match('/^(\d{1,11})(?:\.(\d{1,2}))?$/D', $value, $matches)) return null;
    return (int)$matches[1] * 100 + (int)str_pad($matches[2] ?? '', 2, '0');
}
function vora_payment_find(PDO $db, string $reference, ?int $buyerId = null): ?array {
    $sql = 'SELECT * FROM commerce_payments WHERE payment_reference=?';
    $params = [$reference];
    if ($buyerId !== null) { $sql .= ' AND buyer_id=?'; $params[] = $buyerId; }
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}
function vora_payment_public(array $payment): array {
    return ['reference'=>$payment['payment_reference'], 'checkout_key'=>$payment['checkout_key'], 'status'=>$payment['status'], 'amount_minor'=>(int)$payment['amount_minor'], 'currency'=>$payment['currency'], 'checkout_url'=>$payment['status'] === 'pending' ? $payment['checkout_url'] : null];
}
function vora_monnify_initialize(PDO $db, array $payment, array $user, ?callable $transport = null, ?string $accessToken = null): array {
    if ($payment['status'] !== 'initializing') return $payment;
    $claim = $db->prepare("UPDATE commerce_payments SET initiation_started_at=CURRENT_TIMESTAMP WHERE id=? AND status='initializing' AND initiation_started_at IS NULL");
    $claim->execute([(int)$payment['id']]);
    if (!$claim->rowCount()) return vora_payment_find($db, $payment['payment_reference'], (int)$payment['buyer_id']);
    $settings = vora_monnify_settings();
    if ($settings['mode'] !== $payment['environment']) throw new RuntimeException('The payment environment changed.');
    $body = [
        'amount'=>(int)$payment['amount_minor'] / 100,
        'customerName'=>(string)$user['name'],
        'customerEmail'=>(string)$user['email'],
        'paymentReference'=>$payment['payment_reference'],
        'paymentDescription'=>'VoraMarket order',
        'currencyCode'=>$payment['currency'],
        'contractCode'=>$settings['contract_code'],
        'redirectUrl'=>vora_monnify_redirect_url($settings),
    ];
    $result = $accessToken === null ? vora_monnify_request($settings, '/api/v1/merchant/transactions/init-transaction', 'POST', $body, $transport) : ($transport ?? 'vora_monnify_http')($settings, '/api/v1/merchant/transactions/init-transaction', 'POST', $body, 'Bearer '.$accessToken);
    if (($result['paymentReference'] ?? null) !== $payment['payment_reference']) throw new RuntimeException('Monnify returned a different payment reference.');
    if (array_key_exists('amount', $result) && vora_payment_amount($result['amount']) !== (int)$payment['amount_minor']) throw new RuntimeException('Monnify returned a different checkout amount.');
    if (isset($result['currencyCode']) && $result['currencyCode'] !== $payment['currency']) throw new RuntimeException('Monnify returned a different checkout currency.');
    $url = $result['checkoutUrl'] ?? null;
    $parts = is_string($url) && strlen($url) <= 2048 ? parse_url($url) : false;
    $host = is_array($parts) ? strtolower((string)($parts['host'] ?? '')) : '';
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || !($host === 'monnify.com' || str_ends_with($host, '.monnify.com')) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) throw new RuntimeException('Monnify returned an invalid checkout URL.');
    $transaction = $result['transactionReference'] ?? null;
    if (!is_string($transaction) || $transaction === '' || strlen($transaction) > 150) throw new RuntimeException('Monnify did not return a transaction reference.');
    $stmt = $db->prepare("UPDATE commerce_payments SET checkout_url=?,transaction_reference=?,status=CASE WHEN status='initializing' THEN 'pending' ELSE status END WHERE id=? AND (transaction_reference IS NULL OR transaction_reference=?)");
    $stmt->execute([$url,$transaction,(int)$payment['id'],$transaction]);
    return vora_payment_find($db, $payment['payment_reference'], (int)$payment['buyer_id']);
}
function vora_payment_apply_verification(PDO $db, string $reference, array $result, bool $preserveReview = false): array {
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('SELECT * FROM commerce_payments WHERE payment_reference=? FOR UPDATE');
        $stmt->execute([$reference]);
        $payment = $stmt->fetch();
        if (!$payment) throw new InvalidArgumentException('Payment not found.');
        $stmt = $db->prepare('SELECT id,status FROM commerce_orders WHERE buyer_id=? AND checkout_key=? ORDER BY id FOR UPDATE');
        $stmt->execute([(int)$payment['buyer_id'],$payment['checkout_key']]);
        $orders = $stmt->fetchAll();
        $stmt = $db->prepare('SELECT payment_id FROM commerce_wallet_deposits WHERE payment_id=?');
        $stmt->execute([(int)$payment['id']]);
        $walletDeposit = (bool)$stmt->fetchColumn();
        $providerStatus = strtoupper(is_string($result['paymentStatus'] ?? null) ? $result['paymentStatus'] : '');
        if (!preg_match('/^[A-Z_]{1,40}$/D', $providerStatus)) $providerStatus = 'UNKNOWN';
        $amount = vora_payment_amount($result['amount'] ?? null);
        $amountPaid = vora_payment_amount($result['amountPaid'] ?? null);
        $transaction = $result['transactionReference'] ?? null;
        $valid = ($result['paymentReference'] ?? null) === $payment['payment_reference']
            && ($result['currencyCode'] ?? $result['currency'] ?? null) === $payment['currency']
            && (!array_key_exists('amount', $result) || $amount === (int)$payment['amount_minor'])
            && is_string($transaction) && $transaction !== '' && strlen($transaction) <= 150
            && ($payment['transaction_reference'] === null || $payment['transaction_reference'] === $transaction)
            && (count($orders) > 0 || $walletDeposit);
        $status = $payment['status'];
        if (!$valid) $status = 'review';
        elseif ($preserveReview && $payment['status'] === 'review') $status = 'review';
        elseif ($providerStatus === 'PAID') {
            $cancelled = array_filter($orders, static fn(array $order): bool => $order['status'] === 'cancelled');
            $status = $amountPaid !== null && $amountPaid >= (int)$payment['amount_minor'] && !$cancelled && (!$walletDeposit || $payment['status'] !== 'failed') ? 'paid' : 'review';
        } elseif ($payment['status'] === 'paid') {
            if (in_array($providerStatus, ['REVERSED','REFUNDED'], true)) $status = 'review';
        } elseif (in_array($providerStatus, ['FAILED','EXPIRED'], true) && $amountPaid === 0) {
            $canCancel = !array_filter($orders, static fn(array $order): bool => !in_array($order['status'], ['pending','cancelled'], true));
            if ($canCancel) {
                $ids = array_column(array_filter($orders, static fn(array $order): bool => $order['status'] === 'pending'), 'id');
                if ($ids) {
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $items = $db->prepare("SELECT product_id,SUM(quantity) AS quantity FROM commerce_order_items WHERE order_id IN ($placeholders) GROUP BY product_id ORDER BY product_id");
                    $items->execute($ids);
                    $restore = $db->prepare('UPDATE commerce_products SET stock_quantity=stock_quantity+? WHERE id=?');
                    foreach ($items as $item) $restore->execute([(int)$item['quantity'],(int)$item['product_id']]);
                    $cancel = $db->prepare("UPDATE commerce_orders SET status='cancelled' WHERE id IN ($placeholders) AND status='pending'");
                    $cancel->execute($ids);
                }
                $status = 'failed';
            } else $status = 'review';
        } elseif (in_array($providerStatus, ['PARTIALLY_PAID','OVERPAID','REVERSED','REFUNDED'], true)) $status = 'review';
        elseif ($providerStatus === 'PENDING' && $payment['status'] !== 'failed') $status = $amountPaid !== null && $amountPaid > 0 ? 'review' : 'pending';
        else $status = 'review';
        $stmt = $db->prepare('UPDATE commerce_payments SET status=?,provider_status=?,amount_paid_minor=?,transaction_reference=COALESCE(transaction_reference,?),paid_at=CASE WHEN ?=\'paid\' THEN COALESCE(paid_at,CURRENT_TIMESTAMP) ELSE paid_at END WHERE id=?');
        $stmt->execute([$status,$providerStatus,$amountPaid,is_string($transaction) && strlen($transaction) <= 150 ? $transaction : null,$status,(int)$payment['id']]);
        if ($walletDeposit && (($status === 'paid' && $payment['status'] !== 'paid') || ($status === 'review' && $payment['status'] === 'paid'))) {
            // Serialize balance changes with wallet purchases, and record each transition once.
            $lock = $db->prepare('SELECT id FROM commerce_accounts WHERE id=? FOR UPDATE');
            $lock->execute([(int)$payment['buyer_id']]);
            if (!$lock->fetchColumn()) throw new RuntimeException('Wallet account missing.');
            $entry = $db->prepare('INSERT INTO commerce_wallet_entries (account_id,environment,currency,amount_minor,payment_id,entry_type) VALUES (?,?,?,?,?,?)');
            $entry->execute([(int)$payment['buyer_id'],$payment['environment'],$payment['currency'],$status === 'paid' ? (int)$payment['amount_minor'] : -(int)$payment['amount_minor'],(int)$payment['id'],$status === 'paid' ? 'deposit' : 'deposit_review']);
        }
        $db->commit();
        return vora_payment_find($db, $reference);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
function vora_monnify_reconcile(PDO $db, string $reference, ?callable $transport = null): array {
    $payment = vora_payment_find($db, $reference);
    if (!$payment) throw new InvalidArgumentException('Payment not found.');
    $settings = vora_monnify_settings();
    if ($settings['mode'] !== $payment['environment']) throw new RuntimeException('The payment belongs to another Monnify environment.');
    $result = vora_monnify_request($settings, '/api/v2/merchant/transactions/query?paymentReference='.rawurlencode($reference), 'GET', null, $transport);
    return vora_payment_apply_verification($db, $reference, $result);
}
