CREATE TABLE IF NOT EXISTS commerce_pending_sellers (
  email VARCHAR(254) NOT NULL PRIMARY KEY,
  full_name VARCHAR(150) NOT NULL,
  business_name VARCHAR(150) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  sent_at DATETIME NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commerce_verification_sends (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_hash CHAR(64) NOT NULL,
  sent_at DATETIME NOT NULL,
  KEY idx_verification_ip_time (ip_hash, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commerce_account_contacts (
  account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  phone VARCHAR(40) NOT NULL,
  CONSTRAINT fk_commerce_contact_account FOREIGN KEY (account_id) REFERENCES commerce_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
