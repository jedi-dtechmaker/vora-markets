<?php
// Copy this file to config.php on DirectAdmin. Keep config.php out of Git.
return [
  'db_host' => getenv('DB_HOST') ?: 'localhost',
  'db_name' => getenv('DB_NAME') ?: 'DA_MYSQL_DATABASE',
  'db_user' => getenv('DB_USER') ?: 'DA_MYSQL_USERNAME',
  'db_pass' => getenv('DB_PASS') ?: 'DA_MYSQL_PASSWORD',
  'db_charset' => getenv('DB_CHARSET') ?: 'utf8mb4',
  'ip_salt' => getenv('IP_SALT') ?: 'CHANGE_TO_A_LONG_RANDOM_VALUE',
  'admin_token' => getenv('ADMIN_TOKEN') ?: 'CHANGE_THIS_TO_A_LONG_RANDOM_TOKEN',
];
