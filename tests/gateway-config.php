<?php
declare(strict_types=1);
$directory = sys_get_temp_dir().'/vora-gateway-test-'.bin2hex(random_bytes(6));
mkdir($directory, 0700);
putenv('VORA_GATEWAY_CONFIG_DIR='.$directory);
putenv('BACHS_MODE=sandbox');
putenv('BACHS_LIVE_API_KEY=sk_live_external');
require __DIR__.'/../public/api/bachs-service.php';
function check(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
try {
    check(vora_bachs_mode() === 'sandbox', 'Initial environment mode');
    check(vora_bachs_secret('live', 'api_key') === 'sk_live_external', 'Initial environment key');
    vora_gateway_save(['bachs_mode'=>'live', 'bachs_live_api_key'=>'sk_live_admin', 'bachs_live_webhook_secret'=>'test-webhook']);
    check(vora_bachs_mode() === 'live', 'Saved mode takes priority');
    check(vora_bachs_settings()['api_key'] === 'sk_live_admin', 'Saved key takes priority');
    vora_gateway_save(['bachs_enabled'=>'true']);
    check(vora_bachs_enabled(), 'Saved enabled setting');
    check(vora_bachs_settings()['webhook_secret'] === 'test-webhook', 'Partial update keeps prior credentials');
    check((fileperms(vora_gateway_config_path()) & 0777) === 0600, 'Settings file permissions');
    putenv('VORA_GATEWAY_CONFIG_DIR');
    putenv('VORA_LOCAL_DB_CONFIG=/example/domains/shop/public_html/api/config.php');
    check(vora_gateway_config_path() === '/example/domains/shop/storage/payment-gateways.json', 'Cron finds settings outside public_html');
    putenv('VORA_GATEWAY_CONFIG_DIR='.$directory);
    file_put_contents(vora_gateway_config_path(), '{broken json');
    try { vora_gateway_config(); throw new RuntimeException('Malformed settings should fail'); } catch (RuntimeException $e) { check($e->getMessage() === 'Payment gateway settings could not be read.', 'Malformed settings fail closed'); }
    echo "Gateway configuration checks passed.\n";
} finally {
    foreach (glob($directory.'/*') ?: [] as $file) unlink($file);
    rmdir($directory);
}
