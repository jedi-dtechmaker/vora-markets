<?php
declare(strict_types=1);
require __DIR__.'/../public/api/db.php';

try {
    $sql = file_get_contents(__DIR__.'/../database/20261225_order_management.sql');
    if ($sql === false) throw new RuntimeException('Order management migration is missing.');
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') vora_db()->exec($statement);
    }
} catch (Throwable $error) {
    error_log('Could not prepare local order management tables: '.$error->getMessage());
    exit(1);
}
