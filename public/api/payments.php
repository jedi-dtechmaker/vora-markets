<?php
declare(strict_types=1);
require __DIR__.'/auth.php';
require_once __DIR__.'/bachs-service.php';
require_once __DIR__.'/wallet-service.php';

if (($_GET['event'] ?? '') === 'bachs_webhook') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); vora_json(405, ['error'=>'Method not allowed.']); }
    $raw = file_get_contents('php://input', false, null, 0, 65537);
    if ($raw === false || strlen($raw) > 65536) vora_json(400, ['error'=>'Invalid event.']);
    try {
        $modes = [];
        foreach (['sandbox','live'] as $mode) {
            $secret = vora_bachs_secret($mode, 'webhook_secret');
            if (vora_bachs_verify_webhook((string)($_SERVER['HTTP_X_BACHS_SIGNATURE_V2'] ?? ''), $raw, $secret)) $modes[] = $mode;
        }
        if (!$modes) vora_json(401, ['error'=>'Invalid event.']);
        $event = json_decode($raw, true);
        if (!is_array($event) || !is_array($event['data'] ?? null)) vora_json(400, ['error'=>'Invalid event.']);
        if (!in_array($event['type'] ?? '', ['collection.succeeded','collection.failed','collection.underpaid','checkout.expired'], true)) vora_json(200, ['ok'=>true]);
        $reference = $event['data']['reference'] ?? null;
        $checkout = $event['data']['checkout_id'] ?? null;
        $payment = is_string($reference) && preg_match('/^vora-[a-f0-9]{32}$/D', $reference) ? vora_payment_find(vora_db(), $reference) : null;
        if (!$payment && is_string($checkout) && preg_match('/^chk_[A-Za-z0-9_-]{1,145}$/D', $checkout)) {
            $stmt = vora_db()->prepare("SELECT * FROM commerce_payments WHERE provider='bachs' AND transaction_reference=?");
            $stmt->execute([$checkout]); $payment = $stmt->fetch() ?: null;
        }
        if (!$payment) vora_json(200, ['ok'=>true]);
        if (($payment['provider'] ?? '') !== 'bachs' || !in_array($payment['environment'], $modes, true)) vora_json(401, ['error'=>'Invalid event.']);
        vora_bachs_reconcile(vora_db(), $payment['payment_reference'], $event);
        vora_json(200, ['ok'=>true]);
    } catch (Throwable $error) {
        error_log('Vora Bachs webhook: '.$error->getMessage());
        vora_json(503, ['error'=>'Payment verification is temporarily unavailable.']);
    }
}

if (($_GET['event'] ?? '') === 'webhook') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); vora_json(405, ['error'=>'Method not allowed.']); }
    $raw = file_get_contents('php://input', false, null, 0, 65537);
    if ($raw === false || strlen($raw) > 65536) vora_json(400, ['error'=>'Invalid event.']);
    try {
        $settings = vora_monnify_settings();
        $signature = strtolower((string)($_SERVER['HTTP_MONNIFY_SIGNATURE'] ?? ''));
        if (($settings['mode'] === 'live' || $signature !== '') && (!preg_match('/^[a-f0-9]{128}$/D', $signature) || !hash_equals(hash_hmac('sha512', $raw, $settings['secret_key']), $signature))) vora_json(401, ['error'=>'Invalid event.']);
        $event = json_decode($raw, true);
        if (!is_array($event)) vora_json(400, ['error'=>'Invalid event.']);
        $reference = $event['eventData']['paymentReference'] ?? null;
        if (is_string($reference) && preg_match('/^vora-[a-f0-9]{32}$/D', $reference) && vora_payment_find(vora_db(), $reference)) vora_monnify_reconcile(vora_db(), $reference);
        vora_json(200, ['ok'=>true]);
    } catch (Throwable $error) {
        error_log('Vora Monnify webhook: '.$error->getMessage());
        vora_json(503, ['error'=>'Payment verification is temporarily unavailable.']);
    }
}

vora_require_public_access();
session_set_cookie_params(['httponly'=>true, 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite'=>'Lax', 'path'=>'/']);
session_start();
try {
    $user = vora_current_account();
    if (!$user) vora_json(401, ['error'=>'Please sign in to continue.']);
    $accountId = (int)$user['id'];
    if (($_GET['action'] ?? '') === 'wallet') {
        $db = vora_db();
        if ($_SERVER['REQUEST_METHOD'] === 'GET') vora_json(200, ['wallet'=>vora_wallet_summary($db, $accountId)]);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: GET, POST'); vora_json(405, ['error'=>'Method not allowed.']); }
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) vora_json(415, ['error'=>'JSON required.']);
        if (!vora_wallet_enabled()) vora_json(503, ['error'=>'Wallet funding is not available yet.']);
        $input = vora_input();
        $amount = vora_payment_amount($input['amount'] ?? null);
        $key = $input['checkout_key'] ?? '';
        if ($amount === null || $amount < 100 || $amount > 100000000 || !is_string($key) || !preg_match('/^[a-f0-9-]{36}$/D', $key)) throw new InvalidArgumentException('Enter an amount between ₦1 and ₦1,000,000.');
        $settings = vora_bachs_settings();
        $redirect = vora_bachs_redirect_url(); // Validate the public return host before creating a payment.
        $db->beginTransaction();
        $lock = $db->prepare('SELECT id FROM commerce_accounts WHERE id=? FOR UPDATE');
        $lock->execute([$accountId]);
        if (!$lock->fetchColumn()) throw new RuntimeException('Account unavailable.');
        $stmt = $db->prepare('SELECT p.*,d.payment_id AS wallet_deposit FROM commerce_payments p LEFT JOIN commerce_wallet_deposits d ON d.payment_id=p.id WHERE p.buyer_id=? AND p.checkout_key=?');
        $stmt->execute([$accountId,$key]); $payment = $stmt->fetch();
        if ($payment) {
            if (!$payment['wallet_deposit'] || (int)$payment['amount_minor'] !== $amount || $payment['environment'] !== $settings['mode']) throw new InvalidArgumentException('This funding request has changed. Please start a new one.');
        } else {
            $reference = 'vora-'.bin2hex(random_bytes(16));
            $stmt = $db->prepare("INSERT INTO commerce_payments (buyer_id,checkout_key,payment_reference,amount_minor,currency,environment,provider) VALUES (?,?,?,?,'NGN',?,'bachs')");
            $stmt->execute([$accountId,$key,$reference,$amount,$settings['mode']]);
            $id = (int)$db->lastInsertId();
            $db->prepare('INSERT INTO commerce_wallet_deposits (payment_id) VALUES (?)')->execute([$id]);
            $payment = vora_payment_find($db, $reference, $accountId);
        }
        $db->commit();
        if ($payment['status'] === 'initializing') {
            try { $payment = vora_bachs_initialize($db, $payment, $user, null, vora_app_url().'/wallet?funding=return'); }
            catch (Throwable $error) { error_log('Vora wallet initialization: '.$error->getMessage()); $payment = vora_payment_find($db, $payment['payment_reference'], $accountId); }
        }
        vora_json(200, ['payment'=>vora_payment_public($payment)]);
    }
    $input = $_SERVER['REQUEST_METHOD'] === 'POST' ? vora_input() : $_GET;
    $reference = $input['reference'] ?? '';
    if (!is_string($reference) || !preg_match('/^(?:vora-[a-f0-9]{32}|chk_[A-Za-z0-9_-]{1,145})$/D', $reference)) throw new InvalidArgumentException('Payment not found.');
    $db = vora_db();
    if (str_starts_with($reference, 'chk_')) {
        $stmt = $db->prepare("SELECT * FROM commerce_payments WHERE provider='bachs' AND transaction_reference=? AND buyer_id=?");
        $stmt->execute([$reference, $accountId]); $payment = $stmt->fetch() ?: null;
    } else $payment = vora_payment_find($db, $reference, $accountId);
    if (!$payment) throw new InvalidArgumentException('Payment not found.');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) vora_json(415, ['error'=>'JSON required.']);
        $payment = vora_gateway_reconcile($db, $payment['payment_reference']);
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET, POST'); vora_json(405, ['error'=>'Method not allowed.']); }
    vora_json(200, ['payment'=>vora_payment_public($payment)]);
} catch (InvalidArgumentException $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    vora_json(400, ['error'=>$error->getMessage()]);
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Vora payment error: '.$error->getMessage());
    vora_json(503, ['error'=>'Payment verification is temporarily unavailable. Please try again.']);
}
