-- Password reset links are single-use; session generations invalidate old logins.
CREATE TABLE IF NOT EXISTS commerce_account_security (
  account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  session_generation BIGINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_account_security_account FOREIGN KEY (account_id) REFERENCES commerce_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commerce_password_resets (
  account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  CONSTRAINT fk_password_reset_account FOREIGN KEY (account_id) REFERENCES commerce_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commerce_password_reset_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  email_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  requested_at DATETIME NOT NULL,
  KEY idx_reset_request_ip (ip_hash, requested_at),
  KEY idx_reset_request_email (email_hash, requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
