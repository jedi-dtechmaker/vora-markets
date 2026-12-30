-- Apply after the accounts, order and Bachs payment migrations.
CREATE TABLE IF NOT EXISTS commerce_wallet_deposits (
  payment_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  CONSTRAINT fk_wallet_deposit_payment FOREIGN KEY (payment_id) REFERENCES commerce_payments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commerce_wallet_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  environment ENUM('sandbox','live') NOT NULL,
  currency CHAR(3) NOT NULL,
  amount_minor BIGINT NOT NULL,
  payment_id BIGINT UNSIGNED NOT NULL,
  entry_type ENUM('deposit','deposit_review','purchase') NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wallet_payment_entry (payment_id, entry_type),
  KEY idx_wallet_account (account_id, environment, currency, id),
  CONSTRAINT fk_wallet_entry_account FOREIGN KEY (account_id) REFERENCES commerce_accounts(id),
  CONSTRAINT fk_wallet_entry_payment FOREIGN KEY (payment_id) REFERENCES commerce_payments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
