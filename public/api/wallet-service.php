<?php
declare(strict_types=1);

function vora_wallet_configured(): bool {
    return filter_var(vora_monnify_value('BACHS_WALLET_ENABLED', 'bachs_wallet_enabled', 'true'), FILTER_VALIDATE_BOOLEAN);
}
function vora_wallet_enabled(): bool {
    if (!vora_bachs_enabled() || !vora_wallet_configured()) return false;
    try {
        vora_bachs_settings();
        vora_bachs_redirect_url();
        $db = vora_db();
        $db->query('SELECT payment_id FROM commerce_wallet_deposits LIMIT 0');
        $db->query('SELECT payment_id FROM commerce_wallet_entries LIMIT 0');
        $db->query('SELECT payment_id FROM commerce_bachs_charges LIMIT 0');
        $db->query('SELECT event_id FROM commerce_bachs_risk_events LIMIT 0');
        return true;
    } catch (Throwable $error) {
        error_log('Vora wallet configuration: '.$error->getMessage());
        return false;
    }
}
function vora_wallet_balance(PDO $db, int $accountId, string $environment): int {
    $stmt = $db->prepare("SELECT COALESCE(SUM(amount_minor),0) FROM commerce_wallet_entries WHERE account_id=? AND environment=? AND currency='NGN'");
    $stmt->execute([$accountId, $environment]);
    return (int)$stmt->fetchColumn();
}
function vora_wallet_create_deposit(PDO $db, int $accountId, int $amount, string $key, string $environment): array {
    if ($amount < 100 || $amount > 100000000 || !preg_match('/^[a-f0-9-]{36}$/D', $key) || !in_array($environment, ['sandbox','live'], true)) throw new InvalidArgumentException('Enter an amount between ₦1 and ₦1,000,000.');
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT id FROM commerce_accounts WHERE id=? FOR UPDATE');
        $lock->execute([$accountId]);
        if (!$lock->fetchColumn()) throw new RuntimeException('Account unavailable.');
        $stmt = $db->prepare('SELECT p.*,d.payment_id AS wallet_deposit FROM commerce_payments p LEFT JOIN commerce_wallet_deposits d ON d.payment_id=p.id WHERE p.buyer_id=? AND p.checkout_key=?');
        $stmt->execute([$accountId,$key]);
        $payment = $stmt->fetch();
        if ($payment) {
            if (!$payment['wallet_deposit'] || (int)$payment['amount_minor'] !== $amount || $payment['environment'] !== $environment) throw new InvalidArgumentException('This funding request has changed. Please start a new one.');
        } else {
            $reference = 'vora-'.bin2hex(random_bytes(16));
            $stmt = $db->prepare("INSERT INTO commerce_payments (buyer_id,checkout_key,payment_reference,amount_minor,currency,environment,provider) VALUES (?,?,?,?,'NGN',?,'bachs')");
            $stmt->execute([$accountId,$key,$reference,$amount,$environment]);
            $db->prepare('INSERT INTO commerce_wallet_deposits (payment_id) VALUES (?)')->execute([(int)$db->lastInsertId()]);
            $payment = vora_payment_find($db, $reference, $accountId);
            if (!$payment) throw new RuntimeException('Wallet payment could not be created.');
        }
        $db->commit();
        return $payment;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
/** Called inside the checkout transaction; account locking serializes purchases and deposits. */
function vora_wallet_pay(PDO $db, int $accountId, string $environment, int $paymentId, int $amount): void {
    if (!$db->inTransaction() || $amount <= 0 || !in_array($environment, ['sandbox','live'], true)) throw new RuntimeException('Invalid wallet payment.');
    $lock = $db->prepare('SELECT id FROM commerce_accounts WHERE id=? FOR UPDATE');
    $lock->execute([$accountId]);
    if (!$lock->fetchColumn()) throw new RuntimeException('Wallet account missing.');
    if (vora_wallet_balance($db, $accountId, $environment) < $amount) throw new InvalidArgumentException('Your wallet balance is too low for this order.');
    $stmt = $db->prepare("UPDATE commerce_payments SET status='paid',provider_status='PAID',amount_paid_minor=?,paid_at=CURRENT_TIMESTAMP WHERE id=? AND buyer_id=? AND environment=? AND currency='NGN' AND provider='wallet' AND status='initializing' AND amount_minor=?");
    $stmt->execute([$amount,$paymentId,$accountId,$environment,$amount]);
    if ($stmt->rowCount() !== 1) throw new RuntimeException('Wallet payment could not be completed.');
    $stmt = $db->prepare("INSERT INTO commerce_wallet_entries (account_id,environment,currency,amount_minor,payment_id,entry_type) VALUES (?,?,'NGN',?,?,'purchase')");
    $stmt->execute([$accountId,$environment,-$amount,$paymentId]);
}
function vora_wallet_summary(PDO $db, int $accountId): array {
    $mode = vora_bachs_mode();
    $stmt = $db->prepare("SELECT p.payment_reference AS reference,p.amount_minor,p.currency,p.status,p.provider,p.created_at,CASE WHEN d.payment_id IS NOT NULL THEN 'deposit' ELSE 'purchase' END AS type FROM commerce_payments p LEFT JOIN commerce_wallet_deposits d ON d.payment_id=p.id WHERE p.buyer_id=? AND p.environment=? ORDER BY p.id DESC LIMIT 100");
    $stmt->execute([$accountId, $mode]);
    $pending = $db->prepare("SELECT COALESCE(SUM(p.amount_minor),0) FROM commerce_payments p JOIN commerce_wallet_deposits d ON d.payment_id=p.id WHERE p.buyer_id=? AND p.environment=? AND p.currency='NGN' AND p.status IN ('initializing','pending')");
    $pending->execute([$accountId, $mode]);
    return ['pending_minor'=>(int)$pending->fetchColumn(), 'balance_minor'=>vora_wallet_balance($db, $accountId, $mode), 'currency'=>'NGN', 'mode'=>$mode, 'funding_enabled'=>vora_wallet_enabled(), 'activities'=>$stmt->fetchAll()];
}
