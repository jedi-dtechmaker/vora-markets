<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../public/api/bachs-service.php';

try {
    $db = vora_db();
    $stmt = $db->query("SELECT id,payment_reference FROM commerce_payments WHERE provider='bachs' AND transaction_reference IS NOT NULL AND (status IN ('pending','review') OR (status='failed' AND created_at >= DATE_SUB(NOW(), INTERVAL 2 DAY))) AND updated_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE) ORDER BY updated_at,id LIMIT 25");
    $failed = false;
    foreach ($stmt->fetchAll() as $payment) {
        try { vora_bachs_reconcile($db, $payment['payment_reference']); }
        catch (Throwable $error) { $failed = true; error_log('Bachs reconciliation '.$payment['payment_reference'].': '.$error->getMessage()); }
        $db->prepare('UPDATE commerce_payments SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([(int)$payment['id']]);
    }
    if ($failed) exit(1);
} catch (Throwable $error) {
    error_log('Bachs reconciliation failed: '.$error->getMessage());
    exit(1);
}
