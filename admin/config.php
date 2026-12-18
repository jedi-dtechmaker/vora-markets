<?php
declare(strict_types=1);
$shared = __DIR__ . '/../api/config.php';
$config = is_file($shared) ? (array) require $shared : [];
$local = __DIR__ . '/config.local.php';
if (is_file($local)) $config = array_merge($config, (array) require $local);
foreach (['DB_HOST'=>'db_host','DB_NAME'=>'db_name','DB_USER'=>'db_user','DB_PASS'=>'db_pass','ADMIN_USER'=>'admin_user','ADMIN_PASSWORD_HASH'=>'admin_password_hash','IP_SALT'=>'ip_salt'] as $env => $key) {
    $value = getenv($env);
    if ($value !== false && $value !== '') $config[$key] = $value;
}
return $config;
