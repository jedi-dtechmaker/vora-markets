<?php
declare(strict_types=1);

function vora_wallet_enabled(): bool {
    return vora_bachs_enabled() && filter_var(vora_monnify_value('BACHS_WALLET_ENABLED', 'bachs_wallet_enabled', 'false'), FILTER_VALIDATE_BOOLEAN);
}
function vora_wallet_balance(PDO $db, int $accountId, string $environment): int {
    $stmt = $db->prepare("SELECT COALESCE(SUM(amount_minor),0) FROM commerce_wallet_entries WHERE account_id=? AND environment=? AND currency='NGN'");
    $stmt->execute([$accountId, $environment]);
    return (int)$stmt->fetchColumn();
}
function vora_wallet_summary(PDO $db, int $accountId): array {
    $mode = vora_bachs_mode();
    $stmt = $db->prepare("SELECT p.payment_reference AS reference,p.amount_minor,p.currency,p.status,p.provider,p.created_at,CASE WHEN d.payment_id IS NOT NULL THEN 'deposit' ELSE 'purchase' END AS type FROM commerce_payments p LEFT JOIN commerce_wallet_deposits d ON d.payment_id=p.id WHERE p.buyer_id=? AND p.environment=? ORDER BY p.id DESC LIMIT 100");
    $stmt->execute([$accountId, $mode]);
    $pending = $db->prepare("SELECT COALESCE(SUM(p.amount_minor),0) FROM commerce_payments p JOIN commerce_wallet_deposits d ON d.payment_id=p.id WHERE p.buyer_id=? AND p.environment=? AND p.currency='NGN' AND p.status IN ('initializing','pending')");
    $pending->execute([$accountId, $mode]);
    return ['pending_minor'=>(int)$pending->fetchColumn(), 'balance_minor'=>vora_wallet_balance($db, $accountId, $mode), 'currency'=>'NGN', 'mode'=>$mode, 'funding_enabled'=>vora_wallet_enabled(), 'activities'=>$stmt->fetchAll()];
}
