<?php
declare(strict_types=1);

// Wallet credits are held in full for review after a refund or dispute. Bachs
// amounts may be in another settlement currency, so a partial event must not
// be converted into naira without a verified exchange rate.
function vora_bachs_hold_wallet_payment(PDO $db, int $paymentId, string $environment, string $reason): void {
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT p.*,d.payment_id AS deposit_id FROM commerce_payments p JOIN commerce_wallet_deposits d ON d.payment_id=p.id WHERE p.id=? AND p.provider='bachs' AND p.environment=? FOR UPDATE");
        $stmt->execute([$paymentId, $environment]);
        $payment = $stmt->fetch();
        if ($payment && $payment['status'] !== 'review') {
            if ($payment['status'] === 'paid') {
                $lock = $db->prepare('SELECT id FROM commerce_accounts WHERE id=? FOR UPDATE');
                $lock->execute([(int)$payment['buyer_id']]);
                if (!$lock->fetchColumn()) throw new RuntimeException('Wallet account missing.');
                $entry = $db->prepare("INSERT INTO commerce_wallet_entries (account_id,environment,currency,amount_minor,payment_id,entry_type) VALUES (?,?,?,?,?,'deposit_review')");
                $entry->execute([(int)$payment['buyer_id'], $environment, $payment['currency'], -(int)$payment['amount_minor'], $paymentId]);
            }
            $db->prepare("UPDATE commerce_payments SET status='review',provider_status=? WHERE id=?")->execute([$reason, $paymentId]);
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function vora_bachs_apply_charge_risk(PDO $db, string $environment, string $chargeId): void {
    $stmt = $db->prepare('SELECT c.payment_id,e.event_type FROM commerce_bachs_charges c JOIN commerce_bachs_risk_events e ON e.environment=c.environment AND e.charge_id=c.charge_id WHERE c.environment=? AND c.charge_id=? ORDER BY e.created_at LIMIT 1');
    $stmt->execute([$environment, $chargeId]);
    $risk = $stmt->fetch();
    if ($risk) vora_bachs_hold_wallet_payment($db, (int)$risk['payment_id'], $environment, $risk['event_type'] === 'refund.paid' ? 'REFUNDED' : 'DISPUTED');
}

function vora_bachs_link_wallet_charge(PDO $db, array $payment, string $chargeId): void {
    if (!preg_match('/^ch_[A-Za-z0-9_-]{1,145}$/D', $chargeId)) throw new RuntimeException('Bachs did not provide a valid wallet charge.');
    $stmt = $db->prepare('INSERT INTO commerce_bachs_charges (environment,charge_id,payment_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE charge_id=VALUES(charge_id)');
    $stmt->execute([$payment['environment'], $chargeId, (int)$payment['id']]);
    $stmt = $db->prepare('SELECT payment_id FROM commerce_bachs_charges WHERE environment=? AND charge_id=?');
    $stmt->execute([$payment['environment'], $chargeId]);
    if ((int)$stmt->fetchColumn() !== (int)$payment['id']) throw new RuntimeException('Bachs charge belongs to another payment.');
    // A refund or dispute can arrive before the successful collection event.
    vora_bachs_apply_charge_risk($db, $payment['environment'], $chargeId);
}

/** Call only after verifying the Bachs signature and its environment. */
function vora_bachs_record_wallet_risk(PDO $db, string $environment, array $event): void {
    $eventId = $event['id'] ?? null;
    $type = $event['type'] ?? null;
    $data = is_array($event['data'] ?? null) ? $event['data'] : [];
    $chargeId = $data['charge_id'] ?? null;
    if (!in_array($environment, ['sandbox','live'], true) || !is_string($eventId) || !preg_match('/^evt_[A-Za-z0-9_-]{1,145}$/D', $eventId) || !is_string($chargeId) || !preg_match('/^ch_[A-Za-z0-9_-]{1,145}$/D', $chargeId) || !in_array($type, ['refund.paid','dispute.created','dispute.updated','dispute.lost'], true)) throw new InvalidArgumentException('Invalid Bachs wallet event.');
    if ($type === 'refund.paid' && strtolower((string)($data['status'] ?? '')) !== 'success') throw new InvalidArgumentException('Invalid Bachs refund event.');
    if ($type === 'dispute.updated' && in_array(strtolower((string)($data['status'] ?? '')), ['won','closed','prevented'], true)) return;
    $stmt = $db->prepare('INSERT INTO commerce_bachs_risk_events (environment,event_id,charge_id,event_type) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE event_id=VALUES(event_id)');
    $stmt->execute([$environment, $eventId, $chargeId, $type]);
    $stmt = $db->prepare('SELECT charge_id,event_type FROM commerce_bachs_risk_events WHERE environment=? AND event_id=?');
    $stmt->execute([$environment, $eventId]);
    $stored = $stmt->fetch();
    if (!$stored || $stored['charge_id'] !== $chargeId || $stored['event_type'] !== $type) throw new RuntimeException('Bachs event conflicts with an earlier event.');
    vora_bachs_apply_charge_risk($db, $environment, $chargeId);
}
