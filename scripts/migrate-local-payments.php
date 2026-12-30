<?php
declare(strict_types=1);
require __DIR__.'/../public/api/db.php';

try {
    $sql = file_get_contents(__DIR__.'/../database/20261225_monnify_payments.sql');
    if ($sql === false) throw new RuntimeException('Payment migration is missing.');
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') vora_db()->exec($statement);
    }
    $check = vora_db()->query("SHOW COLUMNS FROM commerce_payments LIKE 'provider'");
    if (!$check->fetch()) {
        vora_db()->exec("ALTER TABLE commerce_payments ADD COLUMN provider VARCHAR(20) NOT NULL DEFAULT 'monnify'");
    }
    $check = vora_db()->query("SHOW INDEX FROM commerce_payments WHERE Key_name='idx_payment_provider'");
    if (!$check->fetch()) vora_db()->exec('CREATE INDEX idx_payment_provider ON commerce_payments (provider, environment, status, updated_at)');
    $sql = file_get_contents(__DIR__.'/../database/20261230_wallet.sql');
    if ($sql === false) throw new RuntimeException('Wallet migration is missing.');
    foreach (explode(';', $sql) as $statement) if (trim($statement) !== '') vora_db()->exec($statement);
    $sql = file_get_contents(__DIR__.'/../database/20261230_bachs_wallet_events.sql');
    if ($sql === false) throw new RuntimeException('Bachs wallet event migration is missing.');
    foreach (explode(';', $sql) as $statement) if (trim($statement) !== '') vora_db()->exec($statement);
} catch (Throwable $error) {
    error_log('Could not prepare local payment tables: '.$error->getMessage());
    exit(1);
}
