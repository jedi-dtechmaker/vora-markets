<?php
declare(strict_types=1);
require __DIR__.'/auth.php';
require __DIR__.'/store-theme.php';
vora_require_public_access();
session_set_cookie_params(['httponly'=>true, 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite'=>'Lax', 'path'=>'/']);
session_start();
try { $user = vora_current_account(); } catch (Throwable $e) { error_log('Vora seller session error: '.$e->getMessage()); vora_json(503, ['error'=>'Account service is unavailable.']); }
if (!$user || $user['role'] !== 'seller') vora_json(403, ['error'=>'Please sign in to a seller account.']);
try {
    $db=vora_db();
    $stmt=$db->prepare('SELECT s.* FROM commerce_stores s JOIN seller_store_ownership o ON o.store_id=s.id WHERE o.account_id=?');
    $stmt->execute([$user['id']]); $store=$stmt->fetch();
    if ($_SERVER['REQUEST_METHOD']==='GET') {
        $products=[];
        if ($store) { $stmt=$db->prepare('SELECT id,name,slug,description,category,price_minor,currency,image_url,stock_quantity,status,marketplace_visible FROM commerce_products WHERE store_id=? ORDER BY id DESC'); $stmt->execute([$store['id']]); $products=$stmt->fetchAll(); }
        $stmt=$db->prepare('SELECT settings FROM seller_onboarding WHERE account_id=?'); $stmt->execute([$user['id']]);
        $settings=json_decode((string)($stmt->fetchColumn() ?: '{}'), true) ?: [];
        $appearance=array_intersect_key($settings,array_flip(['look','fontFamily','primaryColor','backgroundColor']));
        vora_json(200,['store'=>$store ?: null,'products'=>$products,'appearance'=>$appearance]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: GET, POST'); vora_json(405,['error'=>'Method not allowed.']); }
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) vora_json(415,['error'=>'JSON required.']);
    $input=vora_input(); $action=$input['action'] ?? '';
    if ($action==='update_appearance' && $store) {
        $db->beginTransaction();
        $stmt=$db->prepare('SELECT id FROM commerce_accounts WHERE id=? FOR UPDATE'); $stmt->execute([$user['id']]);
        $stmt=$db->prepare('SELECT settings FROM seller_onboarding WHERE account_id=?'); $stmt->execute([$user['id']]);
        $settings=json_decode((string)($stmt->fetchColumn() ?: '{}'), true) ?: [];
        $settings=vora_validate_store_theme($settings, $input['appearance'] ?? null);
        $stmt=$db->prepare("INSERT INTO seller_onboarding (account_id,step,settings) VALUES (?,'choice',?) ON DUPLICATE KEY UPDATE settings=VALUES(settings)");
        $stmt->execute([$user['id'],json_encode($settings,JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);
        $db->commit(); vora_json(200,['ok'=>true]);
    }
    if ($action==='create_store') {
        if ($store) vora_json(409,['error'=>'You already have a store.']);
        $name=vora_text($input['name'] ?? '',150); $country=vora_text($input['country'] ?? '',100); $description=vora_text($input['description'] ?? '',2000);
        if (!$name || !$country) vora_json(422,['error'=>'Enter a store name and country.']);
        $slug=trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name)), '-'); $slug=substr($slug ?: 'store',0,140).'-'.bin2hex(random_bytes(4));
        $db->beginTransaction();
        $stmt=$db->prepare("INSERT INTO commerce_stores (name,slug,description,country,status) VALUES (?,?,?,?,'inactive')"); $stmt->execute([$name,$slug,$description,$country]);
        $stmt=$db->prepare('INSERT INTO seller_store_ownership (account_id,store_id) VALUES (?,?)'); $stmt->execute([$user['id'],$db->lastInsertId()]); $db->commit();
        vora_json(201,['ok'=>true]);
    }
    if ($action==='update_store' && $store) {
        $name=vora_text($input['name'] ?? '',150); $country=vora_text($input['country'] ?? '',100); $description=vora_text($input['description'] ?? '',2000);
        if (!$name || !$country) vora_json(422,['error'=>'Enter a store name and country.']);
        $stmt=$db->prepare('UPDATE commerce_stores SET name=?,country=?,description=? WHERE id=?');
        $stmt->execute([$name,$country,$description,$store['id']]); vora_json(200,['ok'=>true]);
    }
    if (in_array($action, ['add_product','update_product'], true) && $store) {
        $name=vora_text($input['name'] ?? '',180); $category=vora_text($input['category'] ?? '',100); $description=vora_text($input['description'] ?? '',2000); $image=vora_text($input['image_url'] ?? '',2048); $price=$input['price'] ?? ''; $stock=$input['stock'] ?? '';
        if (!$name || !$category || !is_numeric($price) || (float)$price < 0 || (float)$price > 100000000 || !preg_match('/^\d+(\.\d{1,2})?$/', (string)$price) || filter_var($stock,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100000000]])===false || ($image && !vora_valid_image_reference($image))) vora_json(422,['error'=>'Enter a valid name, category, price, stock and image.']);
        $status=$input['status'] ?? 'published';
        if (!in_array($status, ['draft','published'], true)) vora_json(422,['error'=>'Invalid product status.']);
        $visible=array_key_exists('marketplace_visible', $input) ? (empty($input['marketplace_visible']) ? 0 : 1) : 1;
        if ($action==='update_product') {
            $id=filter_var($input['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$id) vora_json(422,['error'=>'Invalid product.']);
            $stmt=$db->prepare('SELECT id FROM commerce_products WHERE id=? AND store_id=?'); $stmt->execute([$id,$store['id']]);
            if (!$stmt->fetch()) vora_json(404,['error'=>'Product not found.']);
            $stmt=$db->prepare('UPDATE commerce_products SET name=?,description=?,category=?,price_minor=?,image_url=?,stock_quantity=?,status=?,marketplace_visible=? WHERE id=? AND store_id=?');
            $stmt->execute([$name,$description,$category,(int)round((float)$price*100),$image ?: null,(int)$stock,$status,$visible,$id,$store['id']]);
            vora_json(200,['ok'=>true]);
        }
        $slug=substr(trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/','-',$name)),'-') ?: 'product',0,170).'-'.bin2hex(random_bytes(4));
        $stmt=$db->prepare("INSERT INTO commerce_products (store_id,name,slug,description,category,price_minor,currency,image_url,stock_quantity,status,marketplace_visible) VALUES (?,?,?,?,?,?,'NGN',?,?,?,?)");
        $stmt->execute([$store['id'],$name,$slug,$description,$category,(int)round((float)$price*100),$image ?: null,(int)$stock,$status,$visible]); vora_json(201,['ok'=>true]);
    }
    vora_json(400,['error'=>'Invalid request.']);
} catch (Throwable $e) { if (isset($db) && $db->inTransaction()) $db->rollBack(); error_log('Vora seller error: '.$e->getMessage()); vora_json(503,['error'=>'Seller workspace is unavailable. Please try again later.']); }
