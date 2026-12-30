<?php
declare(strict_types=1);
// Creates a simulated checkout on Bachs; all local database rows are temporary.
$key = (string)getenv('BACHS_SANDBOX_API_KEY');
if (!str_starts_with($key, 'sk_sandbox_')) throw new RuntimeException('A sandbox API key is required.');
require __DIR__.'/bachs-checkout.php';
putenv('BACHS_SANDBOX_API_KEY='.$key);
putenv('APP_URL=https://voramarkets.com.ng');
$payment = fixture($db, 7);
$reference = 'vora-'.bin2hex(random_bytes(16));
$db->prepare('UPDATE commerce_payments SET payment_reference=? WHERE id=?')->execute([$reference, $payment['id']]);
$payment = vora_payment_find($db, $reference);
$payment = vora_bachs_initialize($db, $payment, ['email'=>'vora-sandbox@example.com','name'=>'Vora sandbox']);
check($payment['status'] === 'pending' && !empty($payment['checkout_url']), 'real sandbox checkout initialized');
$payment = vora_bachs_reconcile($db, $payment['payment_reference']);
check($payment['status'] === 'pending', 'real sandbox checkout remains unpaid before webhook');
echo "Bachs sandbox checkout creation and lookup passed.\n";
