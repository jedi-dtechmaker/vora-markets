-- Apply after 20261230_wallet.sql. Safe to run more than once.
CREATE TABLE IF NOT EXISTS commerce_bachs_charges (
  environment ENUM('sandbox','live') NOT NULL,
  charge_id VARCHAR(150) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  payment_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (environment, charge_id),
  KEY idx_bachs_charge_payment (payment_id),
  CONSTRAINT fk_bachs_charge_payment FOREIGN KEY (payment_id) REFERENCES commerce_payments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commerce_bachs_risk_events (
  environment ENUM('sandbox','live') NOT NULL,
  event_id VARCHAR(150) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  charge_id VARCHAR(150) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  event_type VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (environment, event_id),
  KEY idx_bachs_risk_charge (environment, charge_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
