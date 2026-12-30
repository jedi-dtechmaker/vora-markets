<?php
declare(strict_types=1);
// Run against the local MariaDB connection. All tables below are connection-scoped temporary tables.
require __DIR__.'/../public/api/bachs-service.php';
putenv('BACHS_MODE=sandbox');
putenv('BACHS_SANDBOX_API_KEY=sk_sandbox_test');
putenv('BACHS_SANDBOX_WEBHOOK_SECRET=whsec_test');
putenv('APP_URL=https://example.com');
$db = vora_db();
$db->exec("CREATE TEMPORARY TABLE commerce_payments (id BIGINT PRIMARY KEY AUTO_INCREMENT, buyer_id BIGINT, checkout_key CHAR(36), payment_reference VARCHAR(100), transaction_reference VARCHAR(150) NULL, amount_minor BIGINT, amount_paid_minor BIGINT NULL, currency CHAR(3), environment VARCHAR(10), provider VARCHAR(20), status VARCHAR(20) DEFAULT 'initializing', provider_status VARCHAR(40) NULL, checkout_url VARCHAR(2048) NULL, initiation_started_at TIMESTAMP NULL DEFAULT NULL, paid_at TIMESTAMP NULL DEFAULT NULL)");
$db->exec("CREATE TEMPORARY TABLE commerce_wallet_deposits (payment_id BIGINT PRIMARY KEY)");
$db->exec("CREATE TEMPORARY TABLE commerce_wallet_entries (id BIGINT PRIMARY KEY AUTO_INCREMENT, account_id BIGINT, environment VARCHAR(10), currency CHAR(3), amount_minor BIGINT, payment_id BIGINT, entry_type VARCHAR(20), UNIQUE KEY (payment_id,entry_type))");
$db->exec("CREATE TEMPORARY TABLE commerce_bachs_charges (environment VARCHAR(10),charge_id VARCHAR(150),payment_id BIGINT,PRIMARY KEY(environment,charge_id))");
$db->exec("CREATE TEMPORARY TABLE commerce_bachs_risk_events (environment VARCHAR(10),event_id VARCHAR(150),charge_id VARCHAR(150),event_type VARCHAR(40),created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(environment,event_id))");
$db->exec("CREATE TEMPORARY TABLE commerce_accounts (id BIGINT PRIMARY KEY)");
$db->exec("INSERT INTO commerce_accounts VALUES (1),(2)");
$db->exec("CREATE TEMPORARY TABLE commerce_orders (id BIGINT PRIMARY KEY, buyer_id BIGINT, checkout_key CHAR(36), status VARCHAR(20))");
$db->exec('CREATE TEMPORARY TABLE commerce_order_items (order_id BIGINT, product_id BIGINT, quantity INT)');
$db->exec('CREATE TEMPORARY TABLE commerce_products (id BIGINT PRIMARY KEY, stock_quantity INT)');
function check(bool $condition, string $message): void { if (!$condition) throw new RuntimeException('FAILED: '.$message); }
function fixture(PDO $db, int $n): array {
    $reference = 'vora-'.str_repeat(dechex($n), 32);
    $key = str_pad((string)$n, 36, '0', STR_PAD_LEFT);
    $insert = $db->prepare("INSERT INTO commerce_payments (buyer_id,checkout_key,payment_reference,amount_minor,currency,environment,provider) VALUES (1,?,?,15000,'NGN','sandbox','bachs')");
    $insert->execute([$key,$reference]);
    $db->prepare("INSERT INTO commerce_orders VALUES (?,1,?,'pending')")->execute([$n,$key]);
    $db->prepare('INSERT INTO commerce_products VALUES (?,3)')->execute([$n]);
    $db->prepare('INSERT INTO commerce_order_items VALUES (?,?,2)')->execute([$n,$n]);
    return vora_payment_find($db, $reference);
}
function createSession(PDO $db, array $payment): array {
    $transport = static function (array $settings, string $path, string $method, ?array $body, ?string $idempotency) use ($payment): array {
        check($path === '/v1/checkout-sessions' && $method === 'POST', 'checkout request');
        check($body['pricing'] === ['currency'=>'NGN','amount'=>'150.00'], 'decimal price');
        check($body['reference'] === $payment['payment_reference'] && $idempotency === $payment['payment_reference'], 'reference and idempotency');
        return ['checkout_id'=>'chk_test'.$payment['id'], 'checkout_url'=>'https://sandbox-checkout.bachs.io/c/example', 'amount'=>'150.00', 'currency'=>'NGN', 'reference'=>$payment['payment_reference']];
    };
    $result = vora_bachs_initialize($db, $payment, ['email'=>'sandbox@example.com','name'=>'Test'], $transport);
    check($result['status'] === 'pending', 'checkout pending');
    return $result;
}
function response(array $payment, string $state = 'completed', ?array $charge = ['status'=>'succeeded','amount'=>'1.00','currency'=>'USD']): callable {
    if ($charge !== null && !isset($charge['id'])) $charge['id'] = 'ch_test'.$payment['id'];
    return static fn(array $settings, string $path, string $method, ?array $body, ?string $key): array => [
        'checkout_id'=>$payment['transaction_reference'], 'reference'=>$payment['payment_reference'], 'currency'=>'NGN', 'amount'=>'150.00',
        'status'=>$state, 'payment_status'=>$state === 'completed' ? 'succeeded' : 'requires_payment_method', 'charge'=>$charge,
    ];
}
function successEvent(array $payment): array { return ['type'=>'collection.succeeded','data'=>['checkout_id'=>$payment['transaction_reference'],'reference'=>$payment['payment_reference'],'charge_id'=>'ch_test'.$payment['id'],'status'=>'SUCCEEDED','amount'=>'1.00','currency'=>'USD']]; }
$p = createSession($db, fixture($db, 1));
$p = vora_bachs_reconcile($db, $p['payment_reference'], null, response($p));
check($p['status'] === 'pending', 'polling alone cannot mark paid');
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
check($p['status'] === 'paid' && (int)$p['amount_paid_minor'] === 15000, 'signed success validates base amount across currencies');
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
check($p['status'] === 'paid' && (int)$p['amount_paid_minor'] === 15000, 'duplicate success');
$p = vora_bachs_reconcile($db, $p['payment_reference'], null, response($p, 'completed', ['status'=>'refunded']));
check($p['status'] === 'review', 'refund of a paid session requires review');
$p = vora_bachs_reconcile($db, $p['payment_reference'], null, response($p, 'completed', ['status'=>'refunded']));
check($p['status'] === 'review', 'polling does not clear refund review');
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
check($p['status'] === 'review', 'late duplicate success does not clear review');
$p = createSession($db, fixture($db, 2));
$bad = static fn()=>['checkout_id'=>$p['transaction_reference'],'reference'=>$p['payment_reference'],'currency'=>'NGN','amount'=>'149.00','status'=>'completed','payment_status'=>'succeeded','charge'=>['status'=>'succeeded']];
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), $bad);
check($p['status'] === 'review', 'incorrect base amount goes to review');
$p = createSession($db, fixture($db, 3));
$event = ['type'=>'collection.underpaid','data'=>['checkout_id'=>$p['transaction_reference'],'reference'=>$p['payment_reference']]];
$p = vora_bachs_reconcile($db, $p['payment_reference'], $event, response($p, 'open', ['status'=>'underpaid']));
check($p['status'] === 'review', 'underpayment goes to review');
$p = createSession($db, fixture($db, 4));
$event = ['type'=>'collection.failed','data'=>['checkout_id'=>$p['transaction_reference'],'reference'=>$p['payment_reference']]];
$p = vora_bachs_reconcile($db, $p['payment_reference'], $event, response($p, 'open', ['status'=>'failed']));
check($p['status'] === 'pending', 'failed attempt does not close an open checkout');
$p = vora_bachs_reconcile($db, $p['payment_reference'], null, response($p, 'expired', null));
check($p['status'] === 'failed', 'expired unused session fails');
check((int)$db->query('SELECT stock_quantity FROM commerce_products WHERE id=4')->fetchColumn() === 5, 'expired session restores stock');
$p = vora_bachs_reconcile($db, $p['payment_reference'], null, response($p, 'expired', null));
check((int)$db->query('SELECT stock_quantity FROM commerce_products WHERE id=4')->fetchColumn() === 5, 'repeated expiration restores stock once');
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
check($p['status'] === 'review', 'late payment after cancellation requires review');
$p = fixture($db, 5);
try { vora_bachs_initialize($db, $p, ['email'=>'sandbox@example.com','name'=>'Test'], static function(){ throw new RuntimeException('timeout'); }); } catch (RuntimeException $e) {}
$p = vora_payment_find($db, $p['payment_reference']);
check($p['status'] === 'initializing' && $p['initiation_started_at'] !== null, 'uncertain initialization remains unresolved');
$called = false;
vora_bachs_initialize($db, $p, ['email'=>'sandbox@example.com','name'=>'Test'], static function() use (&$called){ $called = true; return []; });
check(!$called, 'uncertain initialization is not repeated');
// A wallet deposit is credited exactly once only after a signed, verified success.
require_once __DIR__.'/../public/api/wallet-service.php';
$requestKey = '36d10743-7320-4ac9-8177-21ef26ab8bcc';
$created = vora_wallet_create_deposit($db, 1, 25000, $requestKey, 'sandbox');
$retried = vora_wallet_create_deposit($db, 1, 25000, $requestKey, 'sandbox');
check($created['payment_reference'] === $retried['payment_reference'], 'funding request retry uses the same payment');
try { vora_wallet_create_deposit($db, 1, 26000, $requestKey, 'sandbox'); throw new RuntimeException('Changed funding amount accepted'); }
catch (InvalidArgumentException $error) { check(!$db->inTransaction(), 'changed funding request rolls back'); }
$p = fixture($db, 6);
$db->prepare('DELETE FROM commerce_orders WHERE buyer_id=1 AND checkout_key=?')->execute([$p['checkout_key']]);
$db->prepare('INSERT INTO commerce_wallet_deposits (payment_id) VALUES (?)')->execute([$p['id']]);
$p = createSession($db, $p);
$p = vora_bachs_reconcile($db, $p['payment_reference'], null, response($p));
check(vora_wallet_balance($db, 1, 'sandbox') === 0, 'polling does not fund wallet');
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
check(vora_wallet_balance($db, 1, 'sandbox') === 15000, 'confirmed deposit credits wallet');
check(vora_wallet_balance($db, 1, 'live') === 0, 'sandbox deposit cannot credit live wallet');
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
check(vora_wallet_balance($db, 1, 'sandbox') === 15000, 'duplicate webhook cannot double credit');
$p = vora_bachs_reconcile($db, $p['payment_reference'], null, response($p, 'completed', ['status'=>'refunded']));
check($p['status'] === 'review' && vora_wallet_balance($db, 1, 'sandbox') === 0, 'refunded deposit is removed from balance for review');
$p = vora_bachs_reconcile($db, $p['payment_reference'], null, response($p, 'completed', ['status'=>'refunded']));
check(vora_wallet_balance($db, 1, 'sandbox') === 0, 'duplicate refund review cannot double debit');

// A signed refund or dispute places its original deposit in review exactly once.
$p = fixture($db, 8);
$db->prepare('DELETE FROM commerce_orders WHERE buyer_id=1 AND checkout_key=?')->execute([$p['checkout_key']]);
$db->prepare('INSERT INTO commerce_wallet_deposits (payment_id) VALUES (?)')->execute([$p['id']]);
$p = createSession($db, $p);
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
check(vora_wallet_balance($db, 1, 'sandbox') === 15000, 'second deposit credited');
$refund = ['id'=>'evt_refund8','type'=>'refund.paid','data'=>['charge_id'=>'ch_test'.$p['id'],'status'=>'success']];
vora_bachs_record_wallet_risk($db, 'sandbox', $refund);
vora_bachs_record_wallet_risk($db, 'sandbox', $refund);
check(vora_payment_find($db, $p['payment_reference'])['status'] === 'review', 'refund event puts deposit in review');
check(vora_wallet_balance($db, 1, 'sandbox') === 0, 'duplicate refund event reverses credit once');
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
check($p['status'] === 'review' && vora_wallet_balance($db, 1, 'sandbox') === 0, 'late success cannot undo a refund review');

// Remember risk events even when they arrive before the collection webhook.
$p = fixture($db, 9);
$db->prepare('DELETE FROM commerce_orders WHERE buyer_id=1 AND checkout_key=?')->execute([$p['checkout_key']]);
$db->prepare('INSERT INTO commerce_wallet_deposits (payment_id) VALUES (?)')->execute([$p['id']]);
$p = createSession($db, $p);
$dispute = ['id'=>'evt_dispute9','type'=>'dispute.created','data'=>['charge_id'=>'ch_test'.$p['id'],'status'=>'needs_response']];
vora_bachs_record_wallet_risk($db, 'sandbox', $dispute);
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
check($p['status'] === 'review' && vora_wallet_balance($db, 1, 'sandbox') === 0, 'earlier dispute prevents a credit');

$p = fixture($db, 10);
$db->prepare('DELETE FROM commerce_orders WHERE buyer_id=1 AND checkout_key=?')->execute([$p['checkout_key']]);
$db->prepare('INSERT INTO commerce_wallet_deposits (payment_id) VALUES (?)')->execute([$p['id']]);
$p = createSession($db, $p);
$badEvent = successEvent($p); $badEvent['data']['charge_id'] = 'ch_different';
try { vora_bachs_reconcile($db, $p['payment_reference'], $badEvent, response($p)); throw new RuntimeException('Mismatch was accepted'); }
catch (RuntimeException $error) { check($error->getMessage() === 'Bachs charge does not match the checkout.', 'charge mismatch rejected'); }
check(vora_wallet_balance($db, 1, 'sandbox') === 0, 'charge mismatch does not credit wallet');

$p = fixture($db, 11);
$db->prepare('DELETE FROM commerce_orders WHERE buyer_id=1 AND checkout_key=?')->execute([$p['checkout_key']]);
$db->prepare('INSERT INTO commerce_wallet_deposits (payment_id) VALUES (?)')->execute([$p['id']]);
$p = createSession($db, $p);
$p = vora_bachs_reconcile($db, $p['payment_reference'], successEvent($p), response($p));
$db->prepare("INSERT INTO commerce_payments (buyer_id,checkout_key,payment_reference,amount_minor,currency,environment,provider) VALUES (1,?, ?,5000,'NGN','sandbox','wallet')")->execute([str_repeat('p',36),'vora-'.str_repeat('d',32)]);
$purchaseId = (int)$db->lastInsertId();
$db->beginTransaction();
vora_wallet_pay($db, 1, 'sandbox', $purchaseId, 5000);
$db->commit();
check(vora_wallet_balance($db, 1, 'sandbox') === 10000, 'wallet purchase debits confirmed balance');
$db->beginTransaction();
try { vora_wallet_pay($db, 1, 'sandbox', $purchaseId, 5000); throw new RuntimeException('Duplicate purchase accepted'); }
catch (RuntimeException $error) { check($error->getMessage() === 'Wallet payment could not be completed.', 'duplicate purchase rejected'); $db->rollBack(); }
check(vora_wallet_balance($db, 1, 'sandbox') === 10000, 'duplicate purchase does not debit twice');
$db->prepare("INSERT INTO commerce_payments (buyer_id,checkout_key,payment_reference,amount_minor,currency,environment,provider) VALUES (1,?, ?,12000,'NGN','sandbox','wallet')")->execute([str_repeat('q',36),'vora-'.str_repeat('e',32)]);
$tooMuch = (int)$db->lastInsertId();
$db->beginTransaction();
try { vora_wallet_pay($db, 1, 'sandbox', $tooMuch, 12000); throw new RuntimeException('Overdraw accepted'); }
catch (InvalidArgumentException $error) { $db->rollBack(); }
check(vora_wallet_balance($db, 1, 'sandbox') === 10000, 'purchase cannot overdraw the wallet');
$dispute = ['id'=>'evt_dispute11','type'=>'dispute.created','data'=>['charge_id'=>'ch_test'.$p['id'],'status'=>'needs_response']];
vora_bachs_record_wallet_risk($db, 'sandbox', $dispute);
check(vora_wallet_balance($db, 1, 'sandbox') === -5000, 'dispute after spending holds the original deposit');

// checkout.completed reports "paid" and charge.id, while the API can return
// "succeeded" and charge.payment_id. These are the real Bachs response shapes.
$checkoutPayment = vora_wallet_create_deposit($db, 2, 10000, '47e21854-8431-4bda-9288-32fa37bc9cdd', 'sandbox');
$checkoutPayment = vora_bachs_initialize($db, $checkoutPayment, ['email'=>'sandbox@example.com','name'=>'Test'], static fn() => [
    'checkout_id'=>'chk_completed_test', 'checkout_url'=>'https://sandbox-checkout.bachs.io/c/example',
    'amount'=>'100.00', 'currency'=>'NGN',
]);
$checkoutEvent = ['type'=>'checkout.completed','data'=>[
    'checkout_id'=>'chk_completed_test', 'reference'=>$checkoutPayment['payment_reference'],
    'status'=>'completed', 'mode'=>'payment', 'payment_status'=>'paid',
    'amount'=>'100.00', 'currency'=>'NGN', 'charge'=>['id'=>'ch_completed_test','status'=>'succeeded'],
]];
$verified = static fn() => [
    'checkout_id'=>'chk_completed_test', 'reference'=>$checkoutPayment['payment_reference'],
    'status'=>'completed', 'payment_status'=>'succeeded', 'amount'=>'100.00', 'currency'=>'NGN',
    'charge'=>['payment_id'=>'ch_completed_test','status'=>'succeeded'],
];
$mismatch = $checkoutEvent;
$mismatch['data']['charge']['id'] = 'ch_wrong';
try { vora_bachs_reconcile($db, $checkoutPayment['payment_reference'], $mismatch, $verified); throw new RuntimeException('Mismatched charge accepted'); }
catch (RuntimeException $error) { check($error->getMessage() === 'Bachs charge does not match the checkout.', 'checkout charge mismatch rejected'); }
check(vora_wallet_balance($db, 2, 'sandbox') === 0, 'mismatched charge does not fund wallet');
$notPaid = $checkoutEvent;
$notPaid['data']['payment_status'] = 'no_payment_required';
vora_bachs_reconcile($db, $checkoutPayment['payment_reference'], $notPaid, $verified);
check(vora_wallet_balance($db, 2, 'sandbox') === 0, 'completed checkout without payment is not credited');
$checkoutPayment = vora_bachs_reconcile($db, $checkoutPayment['payment_reference'], $checkoutEvent, $verified);
check($checkoutPayment['status'] === 'paid' && vora_wallet_balance($db, 2, 'sandbox') === 10000, 'checkout paid event and succeeded API response credit wallet');
vora_bachs_reconcile($db, $checkoutPayment['payment_reference'], $checkoutEvent, $verified);
$collection = ['type'=>'collection.succeeded','data'=>['checkout_id'=>'chk_completed_test','reference'=>$checkoutPayment['payment_reference'],'charge_id'=>'ch_completed_test','status'=>'SUCCEEDED']];
vora_bachs_reconcile($db, $checkoutPayment['payment_reference'], $collection, $verified);
check(vora_wallet_balance($db, 2, 'sandbox') === 10000, 'duplicate checkout and collection events cannot double credit');

$wrongAmountPayment = vora_wallet_create_deposit($db, 2, 10000, '58f32965-9542-4ceb-a399-43fb48cdaeee', 'sandbox');
$wrongAmountPayment = vora_bachs_initialize($db, $wrongAmountPayment, ['email'=>'sandbox@example.com','name'=>'Test'], static fn() => [
    'checkout_id'=>'chk_wrong_amount', 'checkout_url'=>'https://sandbox-checkout.bachs.io/c/example', 'amount'=>'100.00', 'currency'=>'NGN',
]);
$wrongAmountEvent = $checkoutEvent;
$wrongAmountEvent['data']['checkout_id'] = 'chk_wrong_amount';
$wrongAmountEvent['data']['reference'] = $wrongAmountPayment['payment_reference'];
$wrongAmountEvent['data']['amount'] = '101.00';
$wrongAmountApi = static fn() => [
    'checkout_id'=>'chk_wrong_amount', 'reference'=>$wrongAmountPayment['payment_reference'],
    'status'=>'completed', 'payment_status'=>'succeeded', 'amount'=>'100.00', 'currency'=>'NGN',
    'charge'=>['payment_id'=>'ch_completed_test','status'=>'succeeded'],
];
$wrongAmountPayment = vora_bachs_reconcile($db, $wrongAmountPayment['payment_reference'], $wrongAmountEvent, $wrongAmountApi);
check($wrongAmountPayment['status'] === 'review' && vora_wallet_balance($db, 2, 'sandbox') === 10000, 'mismatched checkout amount is held for review');
$replay = vora_bachs_replay_event(vora_bachs_settings('sandbox'), 'evt_test_replay', static function (array $settings, string $path, string $method, ?array $body): array {
    check($settings['mode'] === 'sandbox' && $path === '/v1/webhooks/replay' && $method === 'POST' && $body === ['event_id'=>'evt_test_replay'], 'replay requests the exact event');
    return ['event_id'=>'evt_test_replay', 'attempt_id'=>'wha_test', 'event_type'=>'checkout.completed'];
});
check($replay['event_type'] === 'checkout.completed', 'replay confirmation is returned');
$endpointTransport = static function (array $settings, string $path, string $method): array {
    check($settings['mode'] === 'sandbox' && $path === '/v1/webhooks/endpoints/whe_test/secret' && $method === 'GET', 'webhook secret fetched for selected endpoint');
    return ['endpoint_id'=>'whe_test', 'url'=>'https://example.com/api/payments?event=bachs_webhook', 'enabled'=>true, 'event_types'=>['checkout.completed'], 'secret'=>'whsec_endpoint_test'];
};
check(vora_bachs_endpoint_secret(vora_bachs_settings('sandbox'), 'whe_test', 'https://example.com', $endpointTransport) === 'whsec_endpoint_test', 'matching webhook secret accepted');
try { vora_bachs_endpoint_secret(vora_bachs_settings('sandbox'), 'whe_test', 'https://another.example', $endpointTransport); throw new RuntimeException('Wrong endpoint accepted'); }
catch (RuntimeException $error) { check($error->getMessage() === 'The Bachs webhook does not match this site or is disabled.', 'wrong endpoint rejected'); }
putenv('BACHS_ENABLED=true');
putenv('BACHS_WALLET_ENABLED=true');
check(vora_wallet_enabled(), 'configured wallet funding is available');
putenv('BACHS_WALLET_ENABLED=false');
check(!vora_wallet_enabled(), 'wallet funding can be disabled');
echo "Bachs checkout state tests passed.\n";
