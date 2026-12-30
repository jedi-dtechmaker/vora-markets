<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../public/api/bachs-service.php';

try {
    $mode = $argv[1] ?? '';
    if (!in_array($mode, ['sandbox','live'], true)) throw new InvalidArgumentException('Choose an environment: php scripts/enable-wallet.php sandbox|live');
    vora_bachs_settings($mode);
    vora_bachs_redirect_url();
    $db = vora_db();
    $db->query('SELECT provider FROM commerce_payments LIMIT 0');
    foreach (['20261230_wallet.sql','20261230_bachs_wallet_events.sql'] as $file) {
        $sql = file_get_contents(__DIR__.'/../database/'.$file);
        if ($sql === false) throw new RuntimeException('Wallet migration is missing: '.$file);
        foreach (explode(';', $sql) as $statement) if (trim($statement) !== '') $db->exec($statement);
    }
    vora_gateway_save(['bachs_mode'=>$mode, 'bachs_enabled'=>'true', 'bachs_wallet_enabled'=>'true']);
    echo 'Bachs wallet funding enabled in '.$mode." mode.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Wallet activation failed: '.$error->getMessage()."\n");
    exit(1);
}
