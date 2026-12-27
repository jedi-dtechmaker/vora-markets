<?php
declare(strict_types=1);
require __DIR__.'/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    vora_json(405, ['error' => 'Method not allowed.']);
}

try {
    vora_json(200, ['waitlist_enabled' => vora_waitlist_enabled(), 'admin_access' => vora_admin_session_active()]);
} catch (Throwable $e) {
    error_log('Vora Market settings error: '.$e->getMessage());
    vora_json(503, ['error' => 'Site settings are temporarily unavailable. Please try again.']);
}
