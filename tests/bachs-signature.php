<?php
declare(strict_types=1);
require __DIR__.'/../public/api/bachs-signature.php';
$body = '{"type":"collection.succeeded"}';
$secret = 'test-secret';
$time = 1700000000;
$signature = hash_hmac('sha256', $time.'.'.$body, $secret);
$cases = [
    ['valid', "t=$time,v1=$signature", $body, $secret, $time, true],
    ['rotation', "t=$time,v1=".str_repeat('0', 64).",v1=$signature", $body, $secret, $time, true],
    ['tampered body', "t=$time,v1=$signature", $body.' ', $secret, $time, false],
    ['wrong secret', "t=$time,v1=$signature", $body, 'wrong', $time, false],
    ['expired', "t=$time,v1=$signature", $body, $secret, $time + 301, false],
    ['future timestamp', "t=$time,v1=$signature", $body, $secret, $time - 301, false],
    ['duplicate timestamps', "t=$time,t=$time,v1=$signature", $body, $secret, $time, false],
    ['missing secret', "t=$time,v1=$signature", $body, '', $time, false],
];
foreach ($cases as [$name, $header, $payload, $key, $now, $expected]) {
    if (vora_bachs_verify_webhook($header, $payload, $key, $now) !== $expected) {
        fwrite(STDERR, "FAILED: $name\n");
        exit(1);
    }
}
echo "Bachs webhook signature checks passed.\n";
