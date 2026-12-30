<?php
// Copy this file to config.php on DirectAdmin. Keep config.php out of Git.
return [
  'db_host' => getenv('DB_HOST') ?: 'localhost',
  'db_name' => getenv('DB_NAME') ?: 'your_database',
  'db_user' => getenv('DB_USER') ?: 'your_database_user',
  'db_pass' => getenv('DB_PASS') ?: '',
  'db_charset' => getenv('DB_CHARSET') ?: 'utf8mb4',
  // Optional: persistent PHP-writable directory outside the public document root.
  // 'media_dir' => '/absolute/path/to/uploads',
  // Configure PHP mail() and use a sender address owned by your domain.
  'mail_from' => getenv('MAIL_FROM') ?: '',
  // Public site origin used in account emails (HTTPS outside local development).
  'app_url' => getenv('APP_URL') ?: 'https://voramarkets.com.ng',
  'ip_salt' => getenv('IP_SALT') ?: 'CHANGE_TO_A_LONG_RANDOM_VALUE',
  'admin_token' => getenv('ADMIN_TOKEN') ?: 'CHANGE_THIS_TO_A_LONG_RANDOM_TOKEN',
  'monnify_enabled' => getenv('MONNIFY_ENABLED') ?: 'false',
  'monnify_mode' => getenv('MONNIFY_MODE') ?: 'sandbox',
  'monnify_api_key' => getenv('MONNIFY_API_KEY') ?: '',
  'monnify_secret_key' => getenv('MONNIFY_SECRET_KEY') ?: '',
  'monnify_contract_code' => getenv('MONNIFY_CONTRACT_CODE') ?: '',
  'bachs_wallet_enabled' => getenv('BACHS_WALLET_ENABLED') ?: 'false',
  'bachs_enabled' => getenv('BACHS_ENABLED') ?: 'false',
  'bachs_mode' => getenv('BACHS_MODE') ?: 'sandbox',
  'bachs_sandbox_api_key' => getenv('BACHS_SANDBOX_API_KEY') ?: '',
  'bachs_sandbox_webhook_secret' => getenv('BACHS_SANDBOX_WEBHOOK_SECRET') ?: '',
  'bachs_live_api_key' => getenv('BACHS_LIVE_API_KEY') ?: '',
  'bachs_live_webhook_secret' => getenv('BACHS_LIVE_WEBHOOK_SECRET') ?: '',
];
