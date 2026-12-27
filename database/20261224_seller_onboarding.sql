-- Persist setup separately so existing stores and their public status are unchanged.
CREATE TABLE IF NOT EXISTS seller_onboarding (
  account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  step VARCHAR(40) NOT NULL DEFAULT 'purpose',
  settings JSON NOT NULL,
  completed_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_seller_onboarding_account FOREIGN KEY (account_id) REFERENCES commerce_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
