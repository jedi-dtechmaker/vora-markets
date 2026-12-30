<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../public/api/monnify-service.php';

try {
    $settings = vora_monnify_settings();
    $db = vora_db();
    $stmt = $db->prepare("SELECT id,payment_reference FROM commerce_payments WHERE provider='monnify' AND environment=? AND (status IN ('initializing','pending','review') OR (status='failed' AND created_at >= DATE_SUB(NOW(), INTERVAL 2 DAY))) AND updated_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE) ORDER BY updated_at,id LIMIT 25");
    $stmt->execute([$settings['mode']]);
    $failed = false;
    foreach ($stmt->fetchAll() as $payment) {
        try { vora_monnify_reconcile($db, $payment['payment_reference']); }
        catch (Throwable $error) { $failed = true; error_log('Monnify reconciliation '.$payment['payment_reference'].': '.$error->getMessage()); }
        $db->prepare('UPDATE commerce_payments SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([(int)$payment['id']]);
    }
    if ($failed) exit(1);
} catch (Throwable $error) {
    error_log('Monnify reconciliation failed: '.$error->getMessage());
    exit(1);
}
