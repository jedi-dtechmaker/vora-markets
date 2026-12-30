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
$db->exec("CREATE TEMPORARY TABLE commerce_accounts (id BIGINT PRIMARY KEY)");
$db->exec("INSERT INTO commerce_accounts VALUES (1)");
$db->exec("CREATE TEMPORARY TABLE commerce_orders (id BIGINT PRIMARY KEY, buyer_id BIGINT, checkout_key CHAR(36), status VARCHAR(20))");
$db->exec('CREATE TEMPORARY TABLE commerce_order_items (order_id BIGINT, product_id BIGINT, quantity INT)');
$db->exec('CREATE TEMPORARY TABLE commerce_products (id BIGINT PRIMARY KEY, stock_quantity INT)');
function check(bool $condition, string $message): void { if (!$condition) throw new RuntimeException('FAILED: '.$message); }
function fixture(PDO $db, int $n): array {
    $reference = 'vora-'.str_repeat(dechex($n), 32);
    $key = str_repeat((string)$n, 36);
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
    return static fn(array $settings, string $path, string $method, ?array $body, ?string $key): array => [
        'checkout_id'=>$payment['transaction_reference'], 'reference'=>$payment['payment_reference'], 'currency'=>'NGN', 'amount'=>'150.00',
        'status'=>$state, 'payment_status'=>$state === 'completed' ? 'succeeded' : 'requires_payment_method', 'charge'=>$charge,
    ];
}
function successEvent(array $payment): array { return ['type'=>'collection.succeeded','data'=>['checkout_id'=>$payment['transaction_reference'],'reference'=>$payment['payment_reference'],'status'=>'SUCCEEDED','amount'=>'1.00','currency'=>'USD']]; }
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
echo "Bachs checkout state tests passed.\n";
