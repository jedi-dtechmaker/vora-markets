<?php
declare(strict_types=1);
require __DIR__.'/auth.php';
require __DIR__.'/monnify-service.php';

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
    $input = $_SERVER['REQUEST_METHOD'] === 'POST' ? vora_input() : $_GET;
    $reference = $input['reference'] ?? '';
    if (!is_string($reference) || !preg_match('/^vora-[a-f0-9]{32}$/D', $reference)) throw new InvalidArgumentException('Payment not found.');
    $db = vora_db();
    $payment = vora_payment_find($db, $reference, $accountId);
    if (!$payment) throw new InvalidArgumentException('Payment not found.');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) vora_json(415, ['error'=>'JSON required.']);
        $payment = vora_monnify_reconcile($db, $reference);
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET, POST'); vora_json(405, ['error'=>'Method not allowed.']); }
    vora_json(200, ['payment'=>vora_payment_public($payment)]);
} catch (InvalidArgumentException $error) {
    vora_json(404, ['error'=>$error->getMessage()]);
} catch (Throwable $error) {
    error_log('Vora payment error: '.$error->getMessage());
    vora_json(503, ['error'=>'Payment verification is temporarily unavailable. Please try again.']);
}
