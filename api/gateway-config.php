<?php
declare(strict_types=1);

// The gateway settings live alongside public_html, outside the published site.
function vora_gateway_config_path(): string {
    $directory = getenv('VORA_GATEWAY_CONFIG_DIR');
    if ($directory !== false && $directory !== '') return rtrim($directory, '/').'/payment-gateways.json';
    $apiConfig = getenv('VORA_LOCAL_DB_CONFIG');
    $root = $apiConfig && basename(dirname($apiConfig)) === 'api' ? dirname($apiConfig, 3) : dirname(__DIR__, 2);
    return $root.'/storage/payment-gateways.json';
}
function vora_gateway_config(): array {
    $path = vora_gateway_config_path();
    if (!is_file($path)) return [];
    $contents = file_get_contents($path);
    $config = $contents === false ? null : json_decode($contents, true);
    if (!is_array($config)) throw new RuntimeException('Payment gateway settings could not be read.');
    return $config;
}
function vora_gateway_save(array $updates): void {
    $path = vora_gateway_config_path();
    $directory = dirname($path);
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) throw new RuntimeException('The payment settings directory is not writable by PHP.');
    $lock = @fopen($path.'.lock', 'c');
    if (!$lock) throw new RuntimeException('The payment settings directory is not writable by PHP.');
    @chmod($path.'.lock', 0600);
    try {
        if (!flock($lock, LOCK_EX)) throw new RuntimeException('Payment settings are currently unavailable.');
        $settings = array_merge(vora_gateway_config(), $updates);
        $json = json_encode($settings, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $temporary = tempnam($directory, '.gateway-');
        if ($temporary === false) throw new RuntimeException('The payment settings directory is not writable by PHP.');
        try {
            if (!chmod($temporary, 0600) || file_put_contents($temporary, $json."\n") === false || !rename($temporary, $path)) throw new RuntimeException('Payment settings could not be saved.');
        } finally {
            if (is_file($temporary)) unlink($temporary);
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
