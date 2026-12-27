<?php
declare(strict_types=1);
require __DIR__.'/api/db.php';

header('Cache-Control: private, no-store');
try {
    if (vora_waitlist_enabled() && !vora_admin_session_active()) {
        header('Location: /', true, 302);
        exit;
    }
} catch (Throwable $error) {
    error_log('Vora page access error: '.$error->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Site access is temporarily unavailable. Please try again.';
    exit;
}

header('Content-Type: text/html; charset=utf-8');
readfile(__DIR__.'/index.html');
