<?php
declare(strict_types=1);

function vora_config(): array {
    static $config;
    if ($config === null) {
        $file = getenv('VORA_LOCAL_DB_CONFIG') ?: __DIR__ . '/config.php';
        $config = is_file($file) ? require $file : [];
    }
    return is_array($config) ? $config : [];
}
function vora_db(): PDO {
    static $pdo;
    if ($pdo instanceof PDO) return $pdo;
    $c = vora_config();
    foreach (['db_host','db_name','db_user','db_pass'] as $key) if (!array_key_exists($key, $c)) throw new RuntimeException('Database is not configured.');
    $dsn = !empty($c['db_socket']) ? 'mysql:unix_socket='.$c['db_socket'] : 'mysql:host='.$c['db_host'];
    $pdo = new PDO($dsn.';dbname='.($c['db_name']).';charset='.($c['db_charset'] ?? 'utf8mb4'), (string)$c['db_user'], (string)$c['db_pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    return $pdo;
}
function vora_json(int $status, array $body): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($body, JSON_UNESCAPED_SLASHES); exit; }
function vora_input(): array { $raw=file_get_contents('php://input') ?: ''; $input=json_decode($raw,true); return is_array($input) ? $input : $_POST; }
function vora_text(mixed $value, int $max=255): string { $value=is_string($value)?trim((string)preg_replace('/[\r\n]+/',' ',$value)):''; return function_exists('mb_substr') ? mb_substr($value,0,$max) : substr($value,0,$max); }
function vora_valid_image_reference(string $value): bool {
    if (preg_match('#^/api/media\?id=[a-f0-9]{32}\.(?:jpg|png|webp)$#D', $value)) return true;
    return (bool)filter_var($value, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($value, PHP_URL_SCHEME)), ['http','https'], true);
}
function vora_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''),0,45); }
function vora_country(): string { foreach (['HTTP_CF_IPCOUNTRY','HTTP_X_COUNTRY_CODE','GEOIP_COUNTRY_CODE'] as $key) { $value=strtoupper(vora_text($_SERVER[$key] ?? '',100)); if ($value !== '') return $value; } return 'Unknown'; }
function vora_ip_hash(): string { $salt=(string)(vora_config()['ip_salt'] ?? ''); return hash('sha256', $salt.'|'.vora_ip()); }
function vora_waitlist_enabled(): bool {
    $stmt = vora_db()->prepare('SELECT setting_value FROM platform_settings WHERE setting_key = ?');
    $stmt->execute(['waitlist_enabled']);
    return $stmt->fetchColumn() === '1';
}
function vora_admin_session_active(): bool {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $cookie = $_COOKIE[session_name()] ?? null;
        if (!is_string($cookie) || $cookie === '') return false;
        session_set_cookie_params(['httponly'=>true, 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite'=>'Lax', 'path'=>'/']);
        if (!session_start(['read_and_close'=>true])) throw new RuntimeException('Admin session is unavailable.');
    }
    return ($_SESSION['vora_admin'] ?? null) === true;
}
function vora_require_public_access(): void {
    try {
        if (vora_admin_session_active()) return;
        if (vora_waitlist_enabled()) vora_json(403, ['error'=>'VoraMarket is currently available to waitlist visitors only.', 'waitlist_required'=>true]);
    } catch (Throwable $error) {
        error_log('Vora access check error: '.$error->getMessage());
        vora_json(503, ['error'=>'Site access is temporarily unavailable. Please try again.']);
    }
}
function vora_admin_authorized(): bool { $expected=(string)(vora_config()['admin_token'] ?? ''); $provided=(string)($_SERVER['HTTP_X_ADMIN_TOKEN'] ?? ($_GET['token'] ?? '')); return $expected !== '' && !str_starts_with($expected,'CHANGE_THIS') && hash_equals($expected,$provided); }
