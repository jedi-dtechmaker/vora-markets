<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$root = $_SERVER['DOCUMENT_ROOT'];
$api = ['waitlist', 'track', 'admin', 'settings', 'catalog', 'account', 'seller', 'onboarding', 'media', 'chat', 'orders', 'payments'];
if (preg_match('#^/api/([a-z]+)/?$#', $path, $matches) && in_array($matches[1], $api, true)) {
    require $root.'/api/'.$matches[1].'.php';
    return true;
}
if (str_starts_with($path, '/api/')) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Not found.']);
    return true;
}
if ($path === '/admin') {
    header('Location: /admin/');
    return true;
}
if (is_file($root.$path) || is_dir($root.$path)) return false;
if (str_starts_with($path, '/admin/')) return false;
if (is_file($root.'/index.html')) {
    require $root.'/page.php';
    return true;
}
return false;
