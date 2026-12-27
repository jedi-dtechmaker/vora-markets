<?php
declare(strict_types=1);
require __DIR__.'/../public/api/db.php';

try {
    $sql = file_get_contents(__DIR__.'/../database/20261225_monnify_payments.sql');
    if ($sql === false) throw new RuntimeException('Payment migration is missing.');
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') vora_db()->exec($statement);
    }
} catch (Throwable $error) {
    error_log('Could not prepare local payment tables: '.$error->getMessage());
    exit(1);
}
