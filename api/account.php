<?php
declare(strict_types=1);
require __DIR__.'/auth.php';
require __DIR__.'/mail.php';

vora_require_public_access();
session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Lax', 'path' => '/']);
session_start();
$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET') {
    try { vora_json(200, ['user' => vora_current_account()]); }
    catch (Throwable $e) { error_log('Vora account session error: '.$e->getMessage()); vora_json(503, ['error'=>'Account service is unavailable. Please try again later.']); }
}
if ($method !== 'POST') { header('Allow: GET, POST'); vora_json(405, ['error' => 'Method not allowed.']); }
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) vora_json(415, ['error' => 'JSON required.']);
$input = vora_input();
$action = $input['action'] ?? '';
if ($action === 'logout') { $_SESSION = []; session_destroy(); vora_json(200, ['user' => null]); }
$email = strtolower(vora_text($input['email'] ?? '', 254));
$password = is_string($input['password'] ?? null) ? $input['password'] : '';

function vora_verification_send(PDO $db, string $email): void {
    $stmt = $db->prepare('SELECT TIMESTAMPDIFF(SECOND, sent_at, NOW()) AS seconds_since_send FROM commerce_pending_sellers WHERE email = ?');
    $stmt->execute([$email]);
    $pending = $stmt->fetch();
    if (!$pending) vora_json(400, ['error' => 'Start seller registration first.']);
    if ((int)$pending['seconds_since_send'] < 60) vora_json(429, ['error' => 'Please wait a minute before requesting another code.']);
    $ip = vora_ip_hash();
    $stmt = $db->prepare('SELECT COUNT(*) FROM commerce_verification_sends WHERE ip_hash = ? AND sent_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $stmt->execute([$ip]);
    if ((int)$stmt->fetchColumn() >= 5) vora_json(429, ['error' => 'Too many verification codes requested. Please try again later.']);
    $code = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    if (!vora_send_mail($email, 'verification', ['code'=>$code])) vora_json(503, ['error' => 'We could not send your verification email. Please try again later.']);
    $stmt = $db->prepare('UPDATE commerce_pending_sellers SET code_hash = ?, expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE), sent_at = NOW(), attempts = 0 WHERE email = ?');
    $stmt->execute([password_hash($code, PASSWORD_DEFAULT), $email]);
    $stmt = $db->prepare('INSERT INTO commerce_verification_sends (ip_hash, sent_at) VALUES (?, NOW())');
    $stmt->execute([$ip]);
    vora_json(200, ['verificationRequired' => true, 'email' => $email, 'resendAfter' => 60]);
}
try {
    $db = vora_db();
    $sendWelcome = false;
    if ($action === 'forgotPassword') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) vora_json(422, ['error'=>'Enter a valid email address.']);
        $appUrl = vora_app_url();
        $generic = ['message'=>'If an account exists for that email, a password reset link has been sent.'];
        $ip = vora_ip_hash();
        $emailHash = hash_hmac('sha256', $email, (string)(vora_config()['ip_salt'] ?? ''));
        $stmt = $db->prepare('SELECT COUNT(*) FROM commerce_password_reset_requests WHERE ip_hash=? AND requested_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
        $stmt->execute([$ip]);
        if ((int)$stmt->fetchColumn() >= 5) vora_json(200, $generic);
        $stmt = $db->prepare('SELECT COUNT(*) FROM commerce_password_reset_requests WHERE email_hash=? AND requested_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
        $stmt->execute([$emailHash]);
        if ((int)$stmt->fetchColumn() >= 1) vora_json(200, $generic);
        $stmt = $db->prepare('INSERT INTO commerce_password_reset_requests (ip_hash,email_hash,requested_at) VALUES (?,?,NOW())');
        $stmt->execute([$ip,$emailHash]);
        $db->beginTransaction();
        $stmt = $db->prepare('SELECT id,full_name FROM commerce_accounts WHERE email=? FOR UPDATE');
        $stmt->execute([$email]); $account = $stmt->fetch();
        if (!$account) { $db->commit(); vora_json(200, $generic); }
        $token = bin2hex(random_bytes(32));
        $stmt = $db->prepare('INSERT INTO commerce_password_resets (account_id,token_hash,expires_at) VALUES (?,?,DATE_ADD(NOW(), INTERVAL 30 MINUTE)) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)');
        $stmt->execute([$account['id'],hash('sha256',$token)]);
        $url = $appUrl.'/reset-password#token='.$token;
        try { $sent = vora_send_mail($email, 'reset', ['name'=>$account['full_name'],'url'=>$url]); }
        catch (Throwable $e) { $sent = false; error_log('Vora password reset email failed: '.$e->getMessage()); }
        if ($sent) $db->commit();
        else { $db->rollBack(); error_log('Vora password reset email could not be sent.'); }
        vora_json(200, $generic);
    } elseif ($action === 'resetPassword') {
        $token = is_string($input['token'] ?? null) ? $input['token'] : '';
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) vora_json(400, ['error'=>'This reset link is invalid or has expired. Request a new link.']);
        if (strlen($password) < 8 || strlen($password) > 72) vora_json(422, ['error'=>'Use a password between 8 and 72 bytes.']);
        $tokenHash = hash('sha256', $token);
        $stmt = $db->prepare('SELECT account_id FROM commerce_password_resets WHERE token_hash=?'); $stmt->execute([$tokenHash]); $accountId = $stmt->fetchColumn();
        if (!$accountId) vora_json(400, ['error'=>'This reset link is invalid or has expired. Request a new link.']);
        $db->beginTransaction();
        $stmt = $db->prepare('SELECT id FROM commerce_accounts WHERE id=? FOR UPDATE'); $stmt->execute([$accountId]);
        if (!$stmt->fetch()) { $db->rollBack(); vora_json(400, ['error'=>'This reset link is invalid or has expired. Request a new link.']); }
        $stmt = $db->prepare('SELECT account_id FROM commerce_password_resets WHERE account_id=? AND token_hash=? AND expires_at > NOW() FOR UPDATE'); $stmt->execute([$accountId,$tokenHash]);
        if (!$stmt->fetch()) { $db->rollBack(); vora_json(400, ['error'=>'This reset link is invalid or has expired. Request a new link.']); }
        $stmt = $db->prepare('UPDATE commerce_accounts SET password_hash=? WHERE id=?'); $stmt->execute([password_hash($password, PASSWORD_DEFAULT),$accountId]);
        $stmt = $db->prepare('INSERT INTO commerce_account_security (account_id,session_generation) VALUES (?,1) ON DUPLICATE KEY UPDATE session_generation=session_generation+1'); $stmt->execute([$accountId]);
        $stmt = $db->prepare('DELETE FROM commerce_password_resets WHERE account_id=?'); $stmt->execute([$accountId]);
        $db->commit();
        unset($_SESSION['account'], $_SESSION['account_generation']); session_regenerate_id(true);
        vora_json(200, ['message'=>'Your password has been updated. Please sign in.']);
    } elseif ($action === 'register') {
        $name = vora_text($input['name'] ?? '', 150);
        $role = $input['role'] ?? '';
        $business = vora_text($input['businessName'] ?? '', 150);
        $phone = vora_text($input['phone'] ?? '', 40);
        if ($role === 'seller' && !$name) $name = $business;
        if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['buyer', 'seller'], true) || ($role === 'seller' && (!$business || !$phone)) || strlen($password) < 8 || strlen($password) > 4096) vora_json(422, ['error' => 'Please complete all fields and use a password of at least 8 characters.']);
        if ($role === 'seller') {
            $stmt = $db->prepare('SELECT id FROM commerce_accounts WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetch()) vora_json(409, ['error' => 'An account with this email already exists. Please sign in.']);
            // A pending code must never confirm credentials changed after that code was sent.
            $stmt = $db->prepare('SELECT expires_at > NOW() AS code_valid, TIMESTAMPDIFF(SECOND, sent_at, NOW()) AS seconds_since_send FROM commerce_pending_sellers WHERE email = ?');
            $stmt->execute([$email]);
            $pending = $stmt->fetch();
            if ($pending && (int)$pending['code_valid'] === 1) {
                // Keep the original credentials bound to the code already sent.
                $resendAfter = max(0, 60 - (int)$pending['seconds_since_send']);
                vora_json(200, ['verificationRequired' => true, 'email' => $email, 'alreadyPending' => true, 'resendAfter' => $resendAfter]);
            }
            $stmt = $db->prepare("INSERT INTO commerce_pending_sellers (email, full_name, business_name, phone, password_hash, code_hash, expires_at, sent_at) VALUES (?, ?, ?, ?, ?, '', NOW(), DATE_SUB(NOW(), INTERVAL 1 DAY)) ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), business_name = VALUES(business_name), phone = VALUES(phone), password_hash = VALUES(password_hash)");
            $stmt->execute([$email, $name, $business, $phone, password_hash($password, PASSWORD_DEFAULT)]);
            vora_verification_send($db, $email);
        }
        $stmt = $db->prepare('INSERT INTO commerce_accounts (full_name, email, password_hash, role, business_name) VALUES (?, ?, ?, ?, ?)');
        try { $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, null]); }
        catch (PDOException $e) { if ($e->getCode() === '23000') vora_json(409, ['error' => 'An account with this email already exists. Please sign in.']); throw $e; }
        $user = ['id' => (int)$db->lastInsertId(), 'name' => $name, 'email' => $email, 'role' => $role, 'businessName' => null];
        $sendWelcome = true;
    } elseif ($action === 'resendVerification') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) vora_json(422, ['error' => 'Enter a valid email address.']);
        vora_verification_send($db, $email);
    } elseif ($action === 'verifyEmail') {
        $code = is_string($input['code'] ?? null) ? $input['code'] : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{4}$/D', $code)) vora_json(422, ['error' => 'Enter the 4-digit code sent to your email.']);
        $db->beginTransaction();
        $stmt = $db->prepare('SELECT *, expires_at <= NOW() AS code_expired FROM commerce_pending_sellers WHERE email = ? FOR UPDATE');
        $stmt->execute([$email]);
        $pending = $stmt->fetch();
        if (!$pending || (int)$pending['code_expired'] === 1) { $db->rollBack(); vora_json(400, ['error' => 'This code has expired. Request another code.']); }
        if ((int)$pending['attempts'] >= 5) { $db->rollBack(); vora_json(429, ['error' => 'Too many incorrect attempts. Request another code.']); }
        if (!password_verify($code, $pending['code_hash'])) {
            $stmt = $db->prepare('UPDATE commerce_pending_sellers SET attempts = attempts + 1 WHERE email = ?');
            $stmt->execute([$email]);
            $db->commit();
            vora_json(400, ['error' => 'Incorrect verification code.']);
        }
        $stmt = $db->prepare("INSERT INTO commerce_accounts (full_name, email, password_hash, role, business_name) VALUES (?, ?, ?, 'seller', ?)");
        try { $stmt->execute([$pending['full_name'], $email, $pending['password_hash'], $pending['business_name']]); }
        catch (PDOException $e) { if ($e->getCode() === '23000') { $db->rollBack(); vora_json(409, ['error' => 'An account with this email already exists. Please sign in.']); } throw $e; }
        $accountId = (int)$db->lastInsertId();
        $stmt = $db->prepare('INSERT INTO commerce_account_contacts (account_id, phone) VALUES (?, ?)');
        $stmt->execute([$accountId, $pending['phone']]);
        $user = ['id' => $accountId, 'name' => $pending['full_name'], 'email' => $email, 'role' => 'seller', 'businessName' => $pending['business_name']];
        $stmt = $db->prepare('DELETE FROM commerce_pending_sellers WHERE email = ?');
        $stmt->execute([$email]);
        $db->commit();
        $sendWelcome = true;
    } elseif ($action === 'login') {
        $stmt = $db->prepare('SELECT * FROM commerce_accounts WHERE email = ?');
        $stmt->execute([$email]);
        $account = $stmt->fetch();
        if (!$account || !password_verify($password, $account['password_hash'])) vora_json(401, ['error' => 'Incorrect email or password.']);
        $user = ['id' => (int)$account['id'], 'name' => $account['full_name'], 'email' => $account['email'], 'role' => $account['role'], 'businessName' => $account['business_name']];
    } else { vora_json(400, ['error' => 'Invalid action.']); }
    session_regenerate_id(true);
    $_SESSION['account'] = $user;
    $_SESSION['account_generation'] = vora_session_generation($db, (int)$user['id']);
    if ($sendWelcome) {
        try { if (!vora_send_mail($user['email'], 'welcome', ['name'=>$user['name'], 'role'=>$user['role']])) error_log('Vora welcome email could not be sent.'); }
        catch (Throwable $e) { error_log('Vora welcome email failed: '.$e->getMessage()); }
    }
    vora_json(200, ['user' => $user]);
} catch (Throwable $e) { if (isset($db) && $db->inTransaction()) $db->rollBack(); error_log('Vora account error: '.$e->getMessage()); vora_json(500, ['error' => 'Account service is unavailable. Please try again later.']); }
