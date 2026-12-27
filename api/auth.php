<?php
declare(strict_types=1);
require_once __DIR__.'/db.php';

function vora_session_generation(PDO $db, int $accountId): ?int {
    $stmt = $db->prepare('SELECT COALESCE(s.session_generation,0) FROM commerce_accounts a LEFT JOIN commerce_account_security s ON s.account_id=a.id WHERE a.id=?');
    $stmt->execute([$accountId]);
    $generation = $stmt->fetchColumn();
    return $generation === false ? null : (int)$generation;
}
function vora_current_account(): ?array {
    $user = $_SESSION['account'] ?? null;
    if (!is_array($user) || empty($user['id'])) return null;
    $generation = vora_session_generation(vora_db(), (int)$user['id']);
    if ($generation === null || (int)($_SESSION['account_generation'] ?? 0) !== $generation) {
        unset($_SESSION['account'], $_SESSION['account_generation']);
        session_regenerate_id(true);
        return null;
    }
    return $user;
}
