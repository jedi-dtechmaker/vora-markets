<?php
declare(strict_types=1);
require __DIR__.'/auth.php';
require __DIR__.'/order-service.php';
require_once __DIR__.'/bachs-service.php';
require_once __DIR__.'/wallet-service.php';
vora_require_public_access();
session_set_cookie_params(['httponly'=>true, 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite'=>'Lax', 'path'=>'/']);
session_start();

function vora_checkout_response(PDO $db, array $user, array $orderIds, ?array $payment, bool $enabled, int $status, ?string $accessToken): never {
    if ($payment && $enabled && $payment['status'] === 'initializing') {
        try { $payment = ($payment['provider'] ?? 'monnify') === 'bachs' ? vora_bachs_initialize($db, $payment, $user) : vora_monnify_initialize($db, $payment, $user, null, $accessToken); }
        catch (Throwable $error) {
            error_log('Vora payment initialization: '.$error->getMessage());
            $payment = vora_payment_find($db, $payment['payment_reference'], (int)$user['id']);
            if (!$payment) throw new RuntimeException('Payment record is unavailable.');
        }
    }
    vora_json($status, ['ok'=>true, 'order_ids'=>$orderIds, 'payment'=>$payment ? vora_payment_public($payment) : null]);
}

try {
    $db = vora_db();
    $view = vora_text($_GET['view'] ?? '', 30);
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'product_reviews') {
        $productId = (int)($_GET['product_id'] ?? 0);
        $stmt = $db->prepare("SELECT r.rating,r.body,r.created_at,SUBSTRING_INDEX(a.full_name,' ',1) AS reviewer_name FROM commerce_reviews r JOIN commerce_accounts a ON a.id=r.buyer_id WHERE r.product_id=? AND r.visible=1 ORDER BY r.id DESC LIMIT 100");
        $stmt->execute([$productId]);
        vora_json(200, ['reviews'=>$stmt->fetchAll()]);
    }
    $user = vora_current_account();
    if (!$user) vora_json(401, ['error'=>'Please sign in to continue.']);
    $accountId = (int)$user['id'];
    $storeId = 0;
    if ($user['role'] === 'seller') {
        $stmt = $db->prepare('SELECT store_id FROM seller_store_ownership WHERE account_id=?');
        $stmt->execute([$accountId]);
        $storeId = (int)$stmt->fetchColumn();
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if ($view === 'seller') {
            if (!$storeId) vora_json(403, ['error'=>'Create a store to manage its orders.']);
            $orders = vora_order_list($db, 'o.store_id=?', [$storeId]);
            $stmt = $db->prepare('SELECT * FROM commerce_discounts WHERE store_id=? ORDER BY id DESC');
            $stmt->execute([$storeId]);
            $discounts = $stmt->fetchAll();
            $stmt = $db->prepare('SELECT d.*,a.full_name AS buyer_name,s.name AS store_name FROM commerce_disputes d JOIN commerce_accounts a ON a.id=d.buyer_id JOIN commerce_stores s ON s.id=d.store_id WHERE d.store_id=? ORDER BY d.id DESC LIMIT 200');
            $stmt->execute([$storeId]);
            vora_json(200, ['orders'=>$orders, 'discounts'=>$discounts, 'disputes'=>$stmt->fetchAll()]);
        }
        $stmt = $db->prepare('SELECT * FROM commerce_addresses WHERE account_id=? ORDER BY id DESC');
        $stmt->execute([$accountId]);
        $addresses = $stmt->fetchAll();
        $stmt = $db->prepare('SELECT d.*,a.full_name AS buyer_name,s.name AS store_name FROM commerce_disputes d JOIN commerce_accounts a ON a.id=d.buyer_id JOIN commerce_stores s ON s.id=d.store_id WHERE d.buyer_id=? ORDER BY d.id DESC LIMIT 200');
        $stmt->execute([$accountId]);
        vora_json(200, ['addresses'=>$addresses, 'orders'=>vora_order_list($db, 'o.buyer_id=?', [$accountId]), 'disputes'=>$stmt->fetchAll(), 'payment_method'=>vora_bachs_enabled() ? 'bachs' : (vora_monnify_enabled() ? 'monnify' : 'offline'), 'wallet_enabled'=>vora_wallet_enabled()]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: GET, POST'); vora_json(405, ['error'=>'Method not allowed.']); }
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) vora_json(415, ['error'=>'JSON required.']);
    $input = vora_input();
    $action = $input['action'] ?? '';
    if ($action === 'save_address') {
        $fields = [];
        foreach (['recipient'=>150,'phone'=>40,'address_line'=>255,'city'=>100,'region'=>100,'country'=>100] as $field=>$max) {
            $fields[$field] = vora_text($input[$field] ?? '', $max);
            if ($fields[$field] === '') throw new InvalidArgumentException('Complete all delivery address fields.');
        }
        $id = (int)($input['id'] ?? 0);
        if ($id) {
            $stmt = $db->prepare('UPDATE commerce_addresses SET recipient=?,phone=?,address_line=?,city=?,region=?,country=? WHERE id=? AND account_id=?');
            $stmt->execute([...array_values($fields), $id, $accountId]);
        } else {
            $stmt = $db->prepare('INSERT INTO commerce_addresses (recipient,phone,address_line,city,region,country,account_id) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([...array_values($fields), $accountId]);
        }
        vora_json(200, ['ok'=>true, 'id'=>$id ?: (int)$db->lastInsertId()]);
    }
    if ($action === 'delete_address') {
        $stmt = $db->prepare('DELETE FROM commerce_addresses WHERE id=? AND account_id=?');
        $stmt->execute([(int)($input['id'] ?? 0), $accountId]);
        vora_json(200, ['ok'=>true]);
    }
    if ($action === 'checkout') {
        $key = is_string($input['checkout_key'] ?? null) ? $input['checkout_key'] : '';
        $cart = $input['items'] ?? null;
        $addressId = (int)($input['address_id'] ?? 0);
        $code = strtoupper(vora_text($input['discount_code'] ?? '', 32));
        if (!preg_match('/^[a-f0-9-]{36}$/D', $key) || !is_array($cart) || count($cart) < 1 || count($cart) > 50) throw new InvalidArgumentException('Your bag is invalid. Please refresh and try again.');
        $useWallet = ($input['payment_method'] ?? '') === 'wallet';
        if ($useWallet && !vora_wallet_enabled()) throw new InvalidArgumentException('Wallet payments are not available.');
        $provider = $useWallet ? 'wallet' : (vora_bachs_enabled() ? 'bachs' : (vora_monnify_enabled() ? 'monnify' : 'offline'));
        $onlinePayment = $provider !== 'offline';
        $paymentSettings = null;
        $accessToken = null;
        if ($provider === 'wallet') {
            $paymentSettings = ['mode'=>vora_bachs_mode()];
        } elseif ($provider === 'bachs') {
            $paymentSettings = vora_bachs_settings();
            vora_bachs_redirect_url();
        } elseif ($provider === 'monnify') {
            $paymentSettings = vora_monnify_settings();
            vora_monnify_redirect_url($paymentSettings);
            $accessToken = vora_monnify_auth($paymentSettings);
        }
        $db->beginTransaction();
        $stmt = $db->prepare('SELECT id FROM commerce_accounts WHERE id=? FOR UPDATE');
        $stmt->execute([$accountId]);
        $stmt = $db->prepare('SELECT id FROM commerce_orders WHERE buyer_id=? AND checkout_key=?');
        $stmt->execute([$accountId, $key]);
        if ($existing = $stmt->fetchAll(PDO::FETCH_COLUMN)) {
            $stmt = $db->prepare('SELECT * FROM commerce_payments WHERE buyer_id=? AND checkout_key=?');
            $stmt->execute([$accountId,$key]);
            $existingPayment = $stmt->fetch() ?: null;
            $db->commit();
            vora_checkout_response($db, $user, $existing, $existingPayment, $onlinePayment, 200, $accessToken);
        }
        $stmt = $db->prepare('SELECT * FROM commerce_addresses WHERE id=? AND account_id=?');
        $stmt->execute([$addressId, $accountId]);
        $address = $stmt->fetch();
        if (!$address) throw new InvalidArgumentException('Choose a saved delivery address.');
        $items = [];
        foreach ($cart as $entry) {
            $id = filter_var($entry['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $quantity = filter_var($entry['quantity'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>100]]);
            if (!$id || !$quantity || isset($items[$id])) throw new InvalidArgumentException('Your bag contains an invalid quantity or product.');
            $items[$id] = ['quantity'=>$quantity, 'price'=>$entry['price_minor'] ?? null, 'currency'=>$entry['currency'] ?? null];
        }
        ksort($items);
        $groups = [];
        $productStmt = $db->prepare("SELECT p.*,s.status AS store_status FROM commerce_products p JOIN commerce_stores s ON s.id=p.store_id WHERE p.id=? FOR UPDATE");
        foreach ($items as $id=>$item) {
            $productStmt->execute([$id]);
            $product = $productStmt->fetch();
            if (!$product || $product['status'] !== 'published' || $product['store_status'] !== 'active' || (int)$product['stock_quantity'] < $item['quantity']) throw new InvalidArgumentException('A product is no longer available in the requested quantity. Please update your bag.');
            if ((int)$item['price'] !== (int)$product['price_minor'] || $item['currency'] !== $product['currency']) throw new InvalidArgumentException('A product price has changed. Remove it from your bag and add it again to see the current price.');
            if ($provider === 'wallet' && $product['currency'] !== 'NGN') throw new InvalidArgumentException('Wallet payments support NGN items only.');
            if ($provider === 'monnify' && $product['currency'] !== 'NGN') throw new InvalidArgumentException('Monnify checkout currently supports NGN items only.');
            if ($provider === 'bachs' && !in_array($product['currency'], ['NGN','USD','GBP','EUR','CAD','AUD','GHS','KES','TZS','MWK','ZMW'], true)) throw new InvalidArgumentException('An item uses a currency that is not available for online checkout.');
            if ($provider === 'bachs' && isset($checkoutCurrency) && $checkoutCurrency !== $product['currency']) throw new InvalidArgumentException('Please check out items in different currencies separately.');
            $checkoutCurrency = $product['currency'];
            if ($onlinePayment && (int)$product['price_minor'] > intdiv(9999999999999, $item['quantity'])) throw new InvalidArgumentException('The order amount is too large for checkout.');
            $groupKey = $product['store_id'].'-'.$product['currency'];
            $groups[$groupKey]['store_id'] = (int)$product['store_id'];
            $groups[$groupKey]['currency'] = $product['currency'];
            $groups[$groupKey]['subtotal'] = ($groups[$groupKey]['subtotal'] ?? 0) + (int)$product['price_minor'] * $item['quantity'];
            if ($onlinePayment && $groups[$groupKey]['subtotal'] > 9999999999999) throw new InvalidArgumentException('The order amount is too large for checkout.');
            $groups[$groupKey]['items'][] = ['product'=>$product, 'quantity'=>$item['quantity']];
        }
        $discountStmt = $db->prepare('SELECT percent_off FROM commerce_discounts WHERE store_id=? AND code=? AND active=1');
        $discountFound = false;
        foreach ($groups as &$group) {
            $group['discount'] = 0;
            if ($code !== '') {
                $discountStmt->execute([$group['store_id'], $code]);
                $percent = $discountStmt->fetchColumn();
                if ($percent !== false) { $group['discount'] = intdiv($group['subtotal'] * (int)$percent, 100); $discountFound = true; }
            }
        }
        unset($group);
        if ($code !== '' && !$discountFound) throw new InvalidArgumentException('That discount code is not active for any store in your bag.');
        $insertOrder = $db->prepare('INSERT INTO commerce_orders (checkout_key,buyer_id,store_id,currency,subtotal_minor,discount_minor,discount_code,recipient,phone,address_line,city,region,country) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $insertItem = $db->prepare('INSERT INTO commerce_order_items (order_id,product_id,product_name,product_slug,quantity,unit_price_minor) VALUES (?,?,?,?,?,?)');
        $stock = $db->prepare('UPDATE commerce_products SET stock_quantity=stock_quantity-? WHERE id=?');
        $orderIds = [];
        foreach ($groups as $group) {
            $insertOrder->execute([$key,$accountId,$group['store_id'],$group['currency'],$group['subtotal'],$group['discount'],$group['discount'] ? $code : null,$address['recipient'],$address['phone'],$address['address_line'],$address['city'],$address['region'],$address['country']]);
            $orderId = (int)$db->lastInsertId();
            $orderIds[] = $orderId;
            foreach ($group['items'] as $item) {
                $product = $item['product'];
                $insertItem->execute([$orderId,$product['id'],$product['name'],$product['slug'],$item['quantity'],$product['price_minor']]);
                $stock->execute([$item['quantity'],$product['id']]);
            }
        }
        $payment = null;
        if ($onlinePayment) {
            $amount = 0;
            foreach ($groups as $group) $amount += $group['subtotal'] - $group['discount'];
            if ($amount <= 0 || $amount > 9999999999999) throw new InvalidArgumentException('Checkout requires a positive total within the supported limit.');
            $reference = 'vora-'.bin2hex(random_bytes(16));
            if ($provider === 'wallet' && vora_wallet_balance($db, $accountId, $paymentSettings['mode']) < $amount) throw new InvalidArgumentException('Your wallet balance is too low for this order.');
            $stmt = $db->prepare('INSERT INTO commerce_payments (buyer_id,checkout_key,payment_reference,amount_minor,currency,environment,provider) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([$accountId,$key,$reference,$amount,$checkoutCurrency,$paymentSettings['mode'],$provider]);
            $paymentId = (int)$db->lastInsertId();
            if ($provider === 'wallet') {
                $stmt = $db->prepare("UPDATE commerce_payments SET status='paid',provider_status='PAID',amount_paid_minor=?,paid_at=CURRENT_TIMESTAMP WHERE id=?");
                $stmt->execute([$amount,$paymentId]);
                $stmt = $db->prepare("INSERT INTO commerce_wallet_entries (account_id,environment,currency,amount_minor,payment_id,entry_type) VALUES (?,?,'NGN',?,?,'purchase')");
                $stmt->execute([$accountId,$paymentSettings['mode'],-$amount,$paymentId]);
            }
            $payment = vora_payment_find($db, $reference, $accountId);
        }
        $db->commit();
        vora_checkout_response($db, $user, $orderIds, $payment, $onlinePayment, 201, $accessToken);
    }
    if ($action === 'update_order') {
        $status = vora_text($input['status'] ?? '', 20);
        $orderId = (int)($input['id'] ?? 0);
        if (($input['as'] ?? '') === 'seller' && $storeId) vora_order_transition($db, $orderId, $status, null, $storeId);
        else vora_order_transition($db, $orderId, $status, $accountId);
        vora_json(200, ['ok'=>true]);
    }
    if ($action === 'save_discount' && $storeId) {
        $code = strtoupper(vora_text($input['code'] ?? '', 32));
        $percent = filter_var($input['percent_off'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>100]]);
        if (!preg_match('/^[A-Z0-9_-]{3,32}$/D', $code) || !$percent) throw new InvalidArgumentException('Use a code of 3–32 letters, numbers, hyphens or underscores and a percentage from 1 to 100.');
        $stmt = $db->prepare('INSERT INTO commerce_discounts (store_id,code,percent_off) VALUES (?,?,?)');
        try { $stmt->execute([$storeId,$code,$percent]); } catch (PDOException $error) { if ($error->getCode() === '23000') throw new InvalidArgumentException('This code already exists for your store.'); throw $error; }
        vora_json(201, ['ok'=>true]);
    }
    if ($action === 'toggle_discount' && $storeId) {
        $stmt = $db->prepare('UPDATE commerce_discounts SET active=1-active WHERE id=? AND store_id=?');
        $stmt->execute([(int)($input['id'] ?? 0),$storeId]);
        vora_json(200, ['ok'=>true]);
    }
    if ($action === 'open_dispute') {
        $orderId = (int)($input['order_id'] ?? 0);
        $reason = vora_text($input['reason'] ?? '', 2000);
        if ($reason === '') throw new InvalidArgumentException('Describe the issue with your order.');
        $stmt = $db->prepare('SELECT store_id FROM commerce_orders WHERE id=? AND buyer_id=?');
        $stmt->execute([$orderId, $accountId]);
        $disputeStore = $stmt->fetchColumn();
        if (!$disputeStore) throw new InvalidArgumentException('Order not found.');
        $stmt = $db->prepare('INSERT INTO commerce_disputes (order_id,buyer_id,store_id,reason) VALUES (?,?,?,?)');
        try { $stmt->execute([$orderId, $accountId, $disputeStore, $reason]); } catch (PDOException $error) { if ($error->getCode() === '23000') throw new InvalidArgumentException('There is already a support request for this order.'); throw $error; }
        vora_json(201, ['ok'=>true]);
    }
    if ($action === 'respond_dispute' && $storeId) {
        $response = vora_text($input['response'] ?? '', 2000);
        $status = vora_text($input['status'] ?? '', 10);
        if ($response === '' || !in_array($status, ['open','closed'], true)) throw new InvalidArgumentException('Enter a response and choose a valid status.');
        $stmt = $db->prepare('UPDATE commerce_disputes SET response=?,status=? WHERE id=? AND store_id=?');
        $stmt->execute([$response,$status,(int)($input['id'] ?? 0),$storeId]);
        if (!$stmt->rowCount()) {
            $check = $db->prepare('SELECT id FROM commerce_disputes WHERE id=? AND store_id=?'); $check->execute([(int)($input['id'] ?? 0),$storeId]);
            if (!$check->fetchColumn()) throw new InvalidArgumentException('Support request not found.');
        }
        vora_json(200, ['ok'=>true]);
    }
    if ($action === 'save_review') {
        $itemId = (int)($input['item_id'] ?? 0);
        $rating = filter_var($input['rating'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>5]]);
        $body = vora_text($input['body'] ?? '', 2000);
        if (!$rating || $body === '') throw new InvalidArgumentException('Choose a rating and write a review.');
        $stmt = $db->prepare("SELECT i.product_id FROM commerce_order_items i JOIN commerce_orders o ON o.id=i.order_id WHERE i.id=? AND o.buyer_id=? AND o.status='delivered'");
        $stmt->execute([$itemId,$accountId]);
        $productId = $stmt->fetchColumn();
        if (!$productId) throw new InvalidArgumentException('Reviews are available for delivered purchases.');
        $stmt = $db->prepare('INSERT INTO commerce_reviews (order_item_id,product_id,buyer_id,rating,body) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating),body=VALUES(body)');
        $stmt->execute([$itemId,$productId,$accountId,$rating,$body]);
        vora_json(200, ['ok'=>true]);
    }
    if ($action === 'delete_review') {
        $stmt = $db->prepare('DELETE FROM commerce_reviews WHERE order_item_id=? AND buyer_id=?');
        $stmt->execute([(int)($input['item_id'] ?? 0),$accountId]);
        vora_json(200, ['ok'=>true]);
    }
    vora_json(400, ['error'=>'Invalid action.']);
} catch (InvalidArgumentException $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    vora_json(422, ['error'=>$error->getMessage()]);
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Vora orders error: '.$error->getMessage());
    vora_json(503, ['error'=>'Order service is unavailable. Please try again.']);
}
