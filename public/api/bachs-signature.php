<?php
declare(strict_types=1);

/** Verify the signed raw Bachs webhook body, including the replay window. */
function vora_bachs_verify_webhook(string $header, string $body, string $secret, ?int $now = null): bool {
    if ($header === '' || $secret === '' || strlen($header) > 4096) return false;
    $timestamp = null;
    $signatures = [];
    foreach (explode(',', $header) as $part) {
        $pair = explode('=', trim($part), 2);
        if (count($pair) !== 2) continue;
        if ($pair[0] === 't') {
            if ($timestamp !== null || !preg_match('/^[0-9]{1,12}$/D', $pair[1])) return false;
            $timestamp = (int)$pair[1];
        } elseif ($pair[0] === 'v1' && preg_match('/^[a-f0-9]{64}$/D', $pair[1])) {
            $signatures[] = $pair[1];
        }
    }
    if ($timestamp === null || !$signatures || abs(($now ?? time()) - $timestamp) > 300) return false;
    $expected = hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    foreach ($signatures as $signature) if (hash_equals($expected, $signature)) return true;
    return false;
}
