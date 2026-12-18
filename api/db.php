<?php
declare(strict_types=1);

function vora_config(): array {
    static $config;
    if ($config === null) {
        $file = __DIR__ . '/config.php';
        $config = is_file($file) ? require $file : [];
    }
    return is_array($config) ? $config : [];
}
function vora_db(): PDO {
    static $pdo;
    if ($pdo instanceof PDO) return $pdo;
    $c = vora_config();
    foreach (['db_host','db_name','db_user','db_pass'] as $key) if (!array_key_exists($key, $c)) throw new RuntimeException('Database is not configured.');
    $pdo = new PDO('mysql:host='.($c['db_host']).';dbname='.($c['db_name']).';charset='.($c['db_charset'] ?? 'utf8mb4'), (string)$c['db_user'], (string)$c['db_pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    return $pdo;
}
function vora_json(int $status, array $body): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($body, JSON_UNESCAPED_SLASHES); exit; }
function vora_input(): array { $raw=file_get_contents('php://input') ?: ''; $input=json_decode($raw,true); return is_array($input) ? $input : $_POST; }
function vora_text(mixed $value, int $max=255): string { $value=is_string($value)?trim((string)preg_replace('/[\r\n]+/',' ',$value)):''; return function_exists('mb_substr') ? mb_substr($value,0,$max) : substr($value,0,$max); }
function vora_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''),0,45); }
function vora_country(): string { foreach (['HTTP_CF_IPCOUNTRY','HTTP_X_COUNTRY_CODE','GEOIP_COUNTRY_CODE'] as $key) { $value=strtoupper(vora_text($_SERVER[$key] ?? '',100)); if ($value !== '') return $value; } return 'Unknown'; }
function vora_ip_hash(): string { $salt=(string)(vora_config()['ip_salt'] ?? ''); return hash('sha256', $salt.'|'.vora_ip()); }
function vora_admin_authorized(): bool { $expected=(string)(vora_config()['admin_token'] ?? ''); $provided=(string)($_SERVER['HTTP_X_ADMIN_TOKEN'] ?? ($_GET['token'] ?? '')); return $expected !== '' && !str_starts_with($expected,'CHANGE_THIS') && hash_equals($expected,$provided); }
