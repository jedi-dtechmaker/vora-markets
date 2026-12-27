CREATE TABLE IF NOT EXISTS seller_store_ownership (
  account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  store_id BIGINT UNSIGNED NOT NULL UNIQUE,
  FOREIGN KEY (account_id) REFERENCES commerce_accounts(id),
  FOREIGN KEY (store_id) REFERENCES commerce_stores(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
