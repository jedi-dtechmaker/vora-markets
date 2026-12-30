-- Apply once after 20261225_monnify_payments.sql. Existing records are Monnify.
ALTER TABLE commerce_payments ADD COLUMN provider VARCHAR(20) NOT NULL DEFAULT 'monnify';
CREATE INDEX idx_payment_provider ON commerce_payments (provider, environment, status, updated_at);
