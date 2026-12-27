<?php
declare(strict_types=1);

function vora_order_transition(PDO $db, int $orderId, string $status, ?int $buyerId = null, ?int $storeId = null): void {
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('SELECT buyer_id,checkout_key FROM commerce_orders WHERE id=?');
        $stmt->execute([$orderId]);
        $lookup = $stmt->fetch();
        if (!$lookup) throw new InvalidArgumentException('Order not found.');
        $stmt = $db->prepare('SELECT status FROM commerce_payments WHERE buyer_id=? AND checkout_key=? FOR UPDATE');
        $stmt->execute([(int)$lookup['buyer_id'], $lookup['checkout_key']]);
        $paymentStatus = $stmt->fetchColumn();
        $stmt = $db->prepare('SELECT * FROM commerce_orders WHERE id=? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order || ($buyerId !== null && (int)$order['buyer_id'] !== $buyerId) || ($storeId !== null && (int)$order['store_id'] !== $storeId)) throw new InvalidArgumentException('Order not found.');
        if ($paymentStatus !== false && !in_array($paymentStatus, ['paid','failed'], true)) throw new InvalidArgumentException('Payment must be verified before this order can be changed.');
        if ($paymentStatus === 'paid' && $status === 'cancelled') throw new InvalidArgumentException('Please contact support about cancelling a paid order. Refunds require review.');
        $transitions = ['pending'=>['confirmed','cancelled'], 'confirmed'=>['shipped','cancelled'], 'shipped'=>['delivered'], 'delivered'=>[], 'cancelled'=>[]];
        if (!in_array($status, $transitions[$order['status']] ?? [], true) || ($buyerId !== null && ($order['status'] !== 'pending' || $status !== 'cancelled'))) throw new InvalidArgumentException('This order cannot be changed to that status.');
        if ($status === 'cancelled') {
            $items = $db->prepare('SELECT product_id,quantity FROM commerce_order_items WHERE order_id=? ORDER BY product_id');
            $items->execute([$orderId]);
            $restore = $db->prepare('UPDATE commerce_products SET stock_quantity=stock_quantity+? WHERE id=?');
            foreach ($items as $item) $restore->execute([(int)$item['quantity'], (int)$item['product_id']]);
        }
        $stmt = $db->prepare('UPDATE commerce_orders SET status=? WHERE id=?');
        $stmt->execute([$status, $orderId]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function vora_order_list(PDO $db, string $condition, array $params): array {
    $stmt = $db->prepare("SELECT o.*,s.name AS store_name,s.slug AS store_slug,a.full_name AS buyer_name,a.email AS buyer_email,COALESCE(p.status,'offline') AS payment_status,p.payment_reference FROM commerce_orders o JOIN commerce_stores s ON s.id=o.store_id JOIN commerce_accounts a ON a.id=o.buyer_id LEFT JOIN commerce_payments p ON p.buyer_id=o.buyer_id AND p.checkout_key=o.checkout_key WHERE $condition ORDER BY o.id DESC LIMIT 200");
    $stmt->execute($params);
    $orders = $stmt->fetchAll();
    if (!$orders) return [];
    $ids = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("SELECT i.*,r.id AS review_id,r.rating,r.body AS review_body,r.visible AS review_visible FROM commerce_order_items i LEFT JOIN commerce_reviews r ON r.order_item_id=i.id WHERE i.order_id IN ($placeholders) ORDER BY i.id");
    $stmt->execute($ids);
    $items = [];
    foreach ($stmt as $item) $items[$item['order_id']][] = $item;
    foreach ($orders as &$order) $order['items'] = $items[$order['id']] ?? [];
    return $orders;
}
