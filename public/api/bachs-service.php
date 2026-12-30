<?php
declare(strict_types=1);
require_once __DIR__.'/monnify-service.php';
require_once __DIR__.'/bachs-signature.php';
require_once __DIR__.'/bachs-wallet-events.php';

function vora_bachs_enabled(): bool {
    return filter_var(vora_monnify_value('BACHS_ENABLED', 'bachs_enabled', 'false'), FILTER_VALIDATE_BOOLEAN);
}
function vora_bachs_mode(): string {
    $mode = strtolower(vora_monnify_value('BACHS_MODE', 'bachs_mode', 'sandbox'));
    if (!in_array($mode, ['sandbox', 'live'], true)) throw new RuntimeException('Invalid Bachs environment.');
    return $mode;
}
function vora_bachs_secret(string $mode, string $kind): string {
    if (!in_array($mode, ['sandbox', 'live'], true) || !in_array($kind, ['api_key', 'webhook_secret'], true)) throw new RuntimeException('Invalid Bachs configuration.');
    $value = vora_monnify_value('BACHS_'.strtoupper($mode).'_'.strtoupper($kind), 'bachs_'.$mode.'_'.$kind);
    // Support the original single-key configuration only in its matching environment.
    if ($value === '' && $kind === 'api_key') {
        $candidate = vora_monnify_value('BACHS_API_KEY', 'bachs_api_key');
        if (str_starts_with($candidate, $mode === 'live' ? 'sk_live_' : 'sk_sandbox_')) $value = $candidate;
    }
    if ($value === '' && $kind === 'webhook_secret' && $mode === vora_bachs_mode()) $value = vora_monnify_value('BACHS_WEBHOOK_SECRET', 'bachs_webhook_secret');
    return $value;
}
function vora_bachs_settings(?string $mode = null): array {
    $mode ??= vora_bachs_mode();
    $key = vora_bachs_secret($mode, 'api_key');
    $secret = vora_bachs_secret($mode, 'webhook_secret');
    if (!str_starts_with($key, $mode === 'live' ? 'sk_live_' : 'sk_sandbox_') || $secret === '' || preg_match('/[\r\n]/', $key.$secret)) throw new RuntimeException('Bachs credentials and webhook secret are required for '.$mode.'.');
    return ['mode'=>$mode, 'api_key'=>$key, 'webhook_secret'=>$secret, 'base'=>$mode === 'live' ? 'https://api.bachs.io' : 'https://sandbox-api.bachs.io'];
}
function vora_bachs_redirect_url(): string {
    $url = vora_app_url();
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if (strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https' || in_array($host, ['localhost', '127.0.0.1', '::1'], true) || filter_var($host, FILTER_VALIDATE_IP)) throw new RuntimeException('Bachs checkout requires a public HTTPS APP_URL.');
    return $url.'/checkout/return';
}
function vora_bachs_http(array $settings, string $path, string $method, ?array $body = null, ?string $idempotencyKey = null): array {
    $headers = ['Accept: application/json', 'Authorization: Bearer '.$settings['api_key']];
    $content = '';
    if ($body !== null) { $headers[] = 'Content-Type: application/json'; $content = json_encode($body, JSON_THROW_ON_ERROR); }
    if ($idempotencyKey !== null) $headers[] = 'Idempotency-Key: '.$idempotencyKey;
    $context = stream_context_create(['http'=>['method'=>$method, 'header'=>implode("\r\n", $headers), 'content'=>$content, 'timeout'=>20, 'ignore_errors'=>true, 'follow_location'=>0], 'ssl'=>['verify_peer'=>true, 'verify_peer_name'=>true]]);
    $raw = @file_get_contents($settings['base'].$path, false, $context);
    $received = $http_response_header ?? [];
    preg_match('/\s(\d{3})\s/', $received[0] ?? '', $matches);
    $status = (int)($matches[1] ?? 0);
    if ($raw === false || $status < 200 || $status >= 300) throw new RuntimeException('Bachs request failed (HTTP '.$status.').');
    $result = json_decode($raw, true);
    if (!is_array($result)) throw new RuntimeException('Bachs returned an invalid response.');
    return $result;
}
function vora_bachs_replay_event(array $settings, string $eventId, ?callable $transport = null): array {
    if (!preg_match('/^evt_[A-Za-z0-9_-]{1,145}$/D', $eventId)) throw new InvalidArgumentException('Enter a valid Bachs event ID.');
    $result = ($transport ?? 'vora_bachs_http')($settings, '/v1/webhooks/replay', 'POST', ['event_id'=>$eventId], null);
    if (($result['event_id'] ?? null) !== $eventId || !is_string($result['attempt_id'] ?? null) || !is_string($result['event_type'] ?? null)) throw new RuntimeException('Bachs did not confirm the webhook replay.');
    return $result;
}
function vora_bachs_endpoint_secret(array $settings, string $endpointId, string $siteUrl, ?callable $transport = null): string {
    if (!preg_match('/^whe_[A-Za-z0-9_-]{1,145}$/D', $endpointId)) throw new InvalidArgumentException('Enter a valid Bachs webhook endpoint ID.');
    $result = ($transport ?? 'vora_bachs_http')($settings, '/v1/webhooks/endpoints/'.rawurlencode($endpointId).'/secret', 'GET', null, null);
    if (($result['endpoint_id'] ?? '') !== $endpointId || ($result['url'] ?? '') !== rtrim($siteUrl, '/').'/api/payments?event=bachs_webhook' || ($result['enabled'] ?? false) !== true) throw new RuntimeException('The Bachs webhook does not match this site or is disabled.');
    if (!is_array($result['event_types'] ?? null) || !in_array('checkout.completed', $result['event_types'], true)) throw new RuntimeException('Subscribe the Bachs webhook to checkout.completed first.');
    $secret = $result['secret'] ?? '';
    if (!is_string($secret) || $secret === '' || strlen($secret) > 2048 || preg_match('/[\r\n]/', $secret)) throw new RuntimeException('Bachs did not return a valid webhook secret.');
    return $secret;
}
function vora_bachs_initialize(PDO $db, array $payment, array $user, ?callable $transport = null, ?string $redirectUrl = null): array {
    if ($payment['status'] !== 'initializing') return $payment;
    $settings = vora_bachs_settings($payment['environment']);
    $redirect = $redirectUrl ?? vora_bachs_redirect_url();
    $claim = $db->prepare("UPDATE commerce_payments SET initiation_started_at=CURRENT_TIMESTAMP WHERE id=? AND status='initializing' AND initiation_started_at IS NULL");
    $claim->execute([(int)$payment['id']]);
    if (!$claim->rowCount()) return vora_payment_find($db, $payment['payment_reference'], (int)$payment['buyer_id']);
    $amount = (int)$payment['amount_minor'];
    $body = [
        'pricing'=>['currency'=>$payment['currency'], 'amount'=>intdiv($amount, 100).'.'.str_pad((string)($amount % 100), 2, '0', STR_PAD_LEFT)],
        'customer'=>['email'=>(string)$user['email'], 'name'=>(string)$user['name']],
        'reference'=>$payment['payment_reference'], 'success_url'=>$redirect, 'cancel_url'=>$redirect,
        'metadata'=>['vora_reference'=>$payment['payment_reference']],
    ];
    $result = ($transport ?? 'vora_bachs_http')($settings, '/v1/checkout-sessions', 'POST', $body, $payment['payment_reference']);
    $checkout = $result['checkout_id'] ?? null;
    $url = $result['checkout_url'] ?? null;
    $parts = is_string($url) && strlen($url) <= 2048 ? parse_url($url) : false;
    $host = is_array($parts) ? strtolower((string)($parts['host'] ?? '')) : '';
    if (!is_string($checkout) || !preg_match('/^chk_[A-Za-z0-9_-]{1,145}$/D', $checkout) || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || !($host === 'bachs.io' || str_ends_with($host, '.bachs.io')) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) throw new RuntimeException('Bachs returned an invalid checkout session.');
    if (isset($result['reference']) && $result['reference'] !== $payment['payment_reference']) throw new RuntimeException('Bachs returned an unexpected reference.');
    if (isset($result['amount']) && vora_payment_amount($result['amount']) !== $amount) throw new RuntimeException('Bachs returned an unexpected amount.');
    if (isset($result['currency']) && $result['currency'] !== $payment['currency']) throw new RuntimeException('Bachs returned an unexpected currency.');
    $stmt = $db->prepare("UPDATE commerce_payments SET checkout_url=?,transaction_reference=?,status=CASE WHEN status='initializing' THEN 'pending' ELSE status END WHERE id=? AND (transaction_reference IS NULL OR transaction_reference=?)");
    $stmt->execute([$url,$checkout,(int)$payment['id'],$checkout]);
    return vora_payment_find($db, $payment['payment_reference'], (int)$payment['buyer_id']);
}

/** Only a signed success event authorizes fulfilment. Polling never makes an order paid. */
function vora_bachs_reconcile(PDO $db, string $reference, ?array $event = null, ?callable $transport = null): array {
    $payment = vora_payment_find($db, $reference);
    if (!$payment || ($payment['provider'] ?? 'monnify') !== 'bachs') throw new InvalidArgumentException('Payment not found.');
    $settings = vora_bachs_settings($payment['environment']);
    $eventData = is_array($event['data'] ?? null) ? $event['data'] : [];
    $checkout = $payment['transaction_reference'] ?: ($eventData['checkout_id'] ?? null);
    if (!is_string($checkout) || !preg_match('/^chk_[A-Za-z0-9_-]{1,145}$/D', $checkout)) throw new RuntimeException('Bachs checkout session is not yet known.');
    if ($event !== null && (($eventData['checkout_id'] ?? null) !== $checkout || (isset($eventData['reference']) && $eventData['reference'] !== $reference))) throw new RuntimeException('Bachs event does not match the checkout.');
    $session = ($transport ?? 'vora_bachs_http')($settings, '/v1/checkout-sessions/'.rawurlencode($checkout), 'GET', null, null);
    $valid = ($session['checkout_id'] ?? null) === $checkout && ($session['reference'] ?? null) === $reference && ($session['currency'] ?? null) === $payment['currency'] && vora_payment_amount($session['amount'] ?? null) === (int)$payment['amount_minor'];
    $status = 'PENDING';
    $amountPaid = '0.00';
    $eventType = $event['type'] ?? '';
    $chargeStatus = strtolower((string)($session['charge']['status'] ?? ''));
    $sessionState = strtolower((string)($session['status'] ?? ''));
    $paymentState = strtolower((string)($session['payment_status'] ?? ''));
    $collectionSuccess = $eventType === 'collection.succeeded';
    $checkoutSuccess = $eventType === 'checkout.completed';
    if ($checkoutSuccess) {
        // Completed setup/free checkouts do not represent a paid wallet deposit.
        if (strtolower((string)($eventData['status'] ?? '')) !== 'completed' || ($eventData['mode'] ?? '') !== 'payment' || !in_array(strtolower((string)($eventData['payment_status'] ?? '')), ['paid','succeeded'], true)) return $payment;
        $valid = $valid && ($eventData['currency'] ?? null) === $payment['currency'] && vora_payment_amount($eventData['amount'] ?? null) === (int)$payment['amount_minor'];
    }
    $successEvent = ($collectionSuccess && strtoupper((string)($eventData['status'] ?? '')) === 'SUCCEEDED') || $checkoutSuccess;
    if ($valid && $successEvent && $sessionState === 'completed' && in_array($paymentState, ['succeeded','paid'], true) && $chargeStatus === 'succeeded') {
        $stmt = $db->prepare('SELECT payment_id FROM commerce_wallet_deposits WHERE payment_id=?');
        $stmt->execute([(int)$payment['id']]);
        if ($stmt->fetchColumn()) {
            $eventCharge = $checkoutSuccess ? ($eventData['charge']['id'] ?? null) : ($eventData['charge_id'] ?? null);
            $sessionCharge = $session['charge']['id'] ?? ($session['charge']['payment_id'] ?? null);
            if ($eventCharge !== null && $sessionCharge !== null && $eventCharge !== $sessionCharge) throw new RuntimeException('Bachs charge does not match the checkout.');
            $chargeId = $eventCharge ?? $sessionCharge;
            if (!is_string($chargeId)) throw new RuntimeException('Bachs wallet payment has no charge reference.');
            vora_bachs_link_wallet_charge($db, $payment, $chargeId);
            $payment = vora_payment_find($db, $reference);
        }
    }
    if ($payment['status'] === 'review' && !$successEvent) return $payment;
    if ($valid && $payment['status'] === 'paid' && !in_array($chargeStatus, ['refunded', 'partially_refunded', 'auto_refunded'], true)) return $payment;
    if (!$valid) $status = 'MISMATCH';
    elseif ($collectionSuccess || $checkoutSuccess) {
        if (!$successEvent) $status = 'OVERPAID';
        elseif ($sessionState !== 'completed' || !in_array($paymentState, ['succeeded','paid'], true) || $chargeStatus !== 'succeeded') throw new RuntimeException('Bachs payment has not settled yet.');
        else { $status = 'PAID'; $amountPaid = intdiv((int)$payment['amount_minor'], 100).'.'.str_pad((string)((int)$payment['amount_minor'] % 100), 2, '0', STR_PAD_LEFT); }
    } elseif ($eventType === 'collection.underpaid' || in_array($chargeStatus, ['underpaid', 'overpaid', 'accepted'], true)) $status = 'PARTIALLY_PAID';
    elseif (in_array($chargeStatus, ['refunded', 'partially_refunded', 'auto_refunded'], true)) $status = 'REFUNDED';
    elseif (in_array($sessionState, ['expired', 'cancelled'], true) && ($session['charge'] ?? null) === null && $paymentState !== 'succeeded') $status = 'EXPIRED';
    elseif (in_array($sessionState, ['expired', 'cancelled'], true)) $status = 'MISMATCH';
    // The common state machine compares base price, never the converted customer charge.
    return vora_payment_apply_verification($db, $reference, [
        'paymentReference'=>$reference, 'transactionReference'=>$checkout,
        'currencyCode'=>$valid ? $payment['currency'] : '',
        'amount'=>$valid ? $session['amount'] : null, 'amountPaid'=>$amountPaid, 'paymentStatus'=>$status,
    ], true);
}
function vora_gateway_reconcile(PDO $db, string $reference): array {
    $payment = vora_payment_find($db, $reference);
    if (!$payment) throw new InvalidArgumentException('Payment not found.');
    return match ($payment['provider'] ?? 'monnify') {
        'bachs' => vora_bachs_reconcile($db, $reference),
        'monnify' => vora_monnify_reconcile($db, $reference),
        default => throw new RuntimeException('Unknown payment provider.'),
    };
}
