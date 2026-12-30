<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../public/api/bachs-service.php';

try {
    $mode = $argv[1] ?? '';
    $endpointId = $argv[2] ?? '';
    if (!in_array($mode, ['sandbox','live'], true)) throw new InvalidArgumentException('Use: php scripts/sync-bachs-webhook.php sandbox|live ENDPOINT_ID');
    $key = vora_bachs_secret($mode, 'api_key');
    if (!str_starts_with($key, $mode === 'live' ? 'sk_live_' : 'sk_sandbox_') || preg_match('/[\r\n]/', $key)) throw new RuntimeException('A Bachs API key is required for '.$mode.'.');
    $settings = ['mode'=>$mode, 'api_key'=>$key, 'base'=>$mode === 'live' ? 'https://api.bachs.io' : 'https://sandbox-api.bachs.io'];
    $secret = vora_bachs_endpoint_secret($settings, $endpointId, vora_app_url());
    vora_gateway_save(['bachs_'.$mode.'_webhook_secret'=>$secret]);
    echo "Bachs webhook signing secret synced for the configured site.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Could not sync Bachs webhook: '.$error->getMessage()."\n");
    exit(1);
}
