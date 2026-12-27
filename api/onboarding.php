<?php
declare(strict_types=1);
require __DIR__.'/auth.php';
require __DIR__.'/store-theme.php';
vora_require_public_access();
session_set_cookie_params(['httponly'=>true, 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite'=>'Lax', 'path'=>'/']);
session_start();
try { $user = vora_current_account(); } catch (Throwable $e) { error_log('Vora onboarding session error: '.$e->getMessage()); vora_json(503, ['error'=>'Account service is unavailable.']); }
if (!$user || ($user['role'] ?? '') !== 'seller') vora_json(403, ['error'=>'Please sign in to a seller account.']);

function onboarding_settings(array $settings, mixed $changes): array {
    if (!is_array($changes)) vora_json(422, ['error'=>'Invalid setup settings.']);
    $limits = ['businessName'=>150,'phone'=>40,'choice'=>30,'builder'=>30,'look'=>40,'headline'=>150,'tagline'=>255,'buttonText'=>50,'bannerUrl'=>2048,'productName'=>180,'category'=>100,'price'=>20,'stock'=>20,'imageUrl'=>2048,'description'=>2000,'shippingFee'=>20,'whatsapp'=>30,'contactEmail'=>254];
    foreach ($limits as $key=>$limit) if (array_key_exists($key, $changes)) {
        if (!is_string($changes[$key]) || strlen($changes[$key]) > $limit) vora_json(422, ['error'=>'Invalid '.$key.'.']);
        $settings[$key] = vora_text($changes[$key], $limit);
    }
    if (array_key_exists('marketplaceVisible', $changes)) {
        if (!is_bool($changes['marketplaceVisible'])) vora_json(422, ['error'=>'Invalid marketplace visibility.']);
        $settings['marketplaceVisible'] = $changes['marketplaceVisible'];
    }
    foreach (['bannerUrl','imageUrl'] as $key) if (!empty($settings[$key]) && !vora_valid_image_reference($settings[$key])) vora_json(422, ['error'=>'Enter a valid image URL or upload an image.']);
    foreach (['phone','whatsapp'] as $key) if (!empty($settings[$key]) && !preg_match('/^[+0-9 ()-]{6,40}$/D', $settings[$key])) vora_json(422, ['error'=>'Enter a valid phone number.']);
    if (!empty($settings['contactEmail']) && !filter_var($settings['contactEmail'], FILTER_VALIDATE_EMAIL)) vora_json(422, ['error'=>'Enter a valid contact email.']);
    foreach (['price','shippingFee'] as $key) if (isset($settings[$key]) && $settings[$key] !== '' && (!preg_match('/^\d+(\.\d{1,2})?$/D', $settings[$key]) || (float)$settings[$key] > 100000000)) vora_json(422, ['error'=>'Enter a valid '.$key.'.']);
    if (isset($settings['stock']) && $settings['stock'] !== '' && (!preg_match('/^\d+$/D', $settings['stock']) || (float)$settings['stock'] > 100000000)) vora_json(422, ['error'=>'Enter a valid stock quantity.']);
    if (!empty($settings['builder']) && !in_array($settings['builder'], ['myself','agent'], true)) vora_json(422, ['error'=>'Invalid builder choice.']);
    if (!empty($settings['choice']) && !in_array($settings['choice'], ['store','workspace'], true)) vora_json(422, ['error'=>'Invalid setup choice.']);
    if (!empty($settings['look']) && !in_array($settings['look'], ['elegant','lisa','modern'], true)) vora_json(422, ['error'=>'Invalid store look.']);
    return vora_validate_store_theme($settings, $changes);
}
try {
    $db = vora_db();
    $stmt = $db->prepare('SELECT s.* FROM commerce_stores s JOIN seller_store_ownership o ON o.store_id=s.id WHERE o.account_id=?');
    $stmt->execute([$user['id']]); $store = $stmt->fetch() ?: null;
    $stmt = $db->prepare('SELECT step, settings, completed_at FROM seller_onboarding WHERE account_id=?');
    $stmt->execute([$user['id']]); $row = $stmt->fetch();
    $settings = $row ? (json_decode($row['settings'], true) ?: []) : [];
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $products = [];
        if ($store) { $stmt = $db->prepare('SELECT id,name,price_minor,currency,status FROM commerce_products WHERE store_id=? ORDER BY id DESC'); $stmt->execute([$store['id']]); $products = $stmt->fetchAll(); }
        vora_json(200, ['step'=>$row['step'] ?? 'choice', 'settings'=>$settings, 'completed_at'=>$row['completed_at'] ?? null, 'store'=>$store, 'products'=>$products]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: GET, POST'); vora_json(405, ['error'=>'Method not allowed.']); }
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) vora_json(415, ['error'=>'JSON required.']);
    $input = vora_input(); $action = $input['action'] ?? 'save';
    if (!in_array($action, ['save','publish'], true)) vora_json(400, ['error'=>'Invalid request.']);
    $settings = onboarding_settings($settings, $input['settings'] ?? []);
    if ($action === 'save') {
        $step = $input['step'] ?? ($row['step'] ?? 'choice');
        if (!in_array($step, ['choice','builder','look','customize','product','fees','messaging','publish'], true)) vora_json(422, ['error'=>'Invalid setup step.']);
        $stmt = $db->prepare('INSERT INTO seller_onboarding (account_id,step,settings) VALUES (?,?,?) ON DUPLICATE KEY UPDATE step=VALUES(step),settings=VALUES(settings)');
        $stmt->execute([$user['id'], $step, json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);
        vora_json(200, ['ok'=>true,'step'=>$step,'settings'=>$settings]);
    }
    foreach (['businessName','look','productName','category','price','stock'] as $key) if (!isset($settings[$key]) || $settings[$key] === '') vora_json(422, ['error'=>'Complete your store and first product before publishing.']);
    if (($settings['choice'] ?? 'store') !== 'store') vora_json(422, ['error'=>'Choose to set up a store before publishing.']);
    $db->beginTransaction();
    // Lock the account so duplicate requests cannot create duplicate stores or products.
    $stmt = $db->prepare('SELECT id FROM commerce_accounts WHERE id=? FOR UPDATE'); $stmt->execute([$user['id']]);
    $stmt = $db->prepare('SELECT completed_at FROM seller_onboarding WHERE account_id=?'); $stmt->execute([$user['id']]); $completed = $stmt->fetchColumn();
    $stmt = $db->prepare('SELECT s.* FROM commerce_stores s JOIN seller_store_ownership o ON o.store_id=s.id WHERE o.account_id=?'); $stmt->execute([$user['id']]); $store = $stmt->fetch() ?: null;
    if ($completed && $store) { $db->commit(); vora_json(200, ['ok'=>true,'store_slug'=>$store['slug']]); }
    if (!$store) {
        $slug = substr(trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $settings['businessName'])), '-') ?: 'store', 0, 140).'-'.bin2hex(random_bytes(4));
        $stmt = $db->prepare("INSERT INTO commerce_stores (name,slug,description,country,status) VALUES (?,?,'','Nigeria','inactive')"); $stmt->execute([$settings['businessName'],$slug]);
        $store = ['id'=>$db->lastInsertId(),'slug'=>$slug];
        $stmt = $db->prepare('INSERT INTO seller_store_ownership (account_id,store_id) VALUES (?,?)'); $stmt->execute([$user['id'],$store['id']]);
    }
    {
        $slug = substr(trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $settings['productName'])), '-') ?: 'product', 0, 170).'-'.bin2hex(random_bytes(4));
        $stmt = $db->prepare("INSERT INTO commerce_products (store_id,name,slug,description,category,price_minor,currency,image_url,stock_quantity,status,marketplace_visible) VALUES (?,?,?,?,?,?,'NGN',?,?,'published',?)");
        $stmt->execute([$store['id'],$settings['productName'],$slug,$settings['description'] ?? '',$settings['category'],(int)round((float)$settings['price']*100),($settings['imageUrl'] ?? '') ?: null,(int)$settings['stock'],($settings['marketplaceVisible'] ?? true) ? 1 : 0]);
    }
    $stmt = $db->prepare("UPDATE commerce_stores SET status='active' WHERE id=?"); $stmt->execute([$store['id']]);
    $stmt = $db->prepare("INSERT INTO seller_onboarding (account_id,step,settings,completed_at) VALUES (?,'publish',?,CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE step='publish',settings=VALUES(settings),completed_at=CURRENT_TIMESTAMP");
    $stmt->execute([$user['id'], json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);
    $db->commit(); vora_json(200, ['ok'=>true,'store_slug'=>$store['slug']]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Vora onboarding error: '.$e->getMessage());
    vora_json(503, ['error'=>'Store setup is unavailable. Please try again later.']);
}
