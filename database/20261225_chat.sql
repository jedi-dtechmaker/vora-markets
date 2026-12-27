-- Conversations connect a storefront with a customer account. The existing
-- assistant conversation remains separate from these messages.
CREATE TABLE IF NOT EXISTS commerce_chat_conversations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  store_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  seller_id BIGINT UNSIGNED NOT NULL,
  customer_read_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  seller_read_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_store_customer_seller (store_id, customer_id, seller_id),
  KEY idx_chat_customer_updated (customer_id, updated_at),
  KEY idx_chat_seller_updated (seller_id, updated_at),
  CONSTRAINT fk_chat_store FOREIGN KEY (store_id) REFERENCES commerce_stores(id),
  CONSTRAINT fk_chat_customer FOREIGN KEY (customer_id) REFERENCES commerce_accounts(id),
  CONSTRAINT fk_chat_seller FOREIGN KEY (seller_id) REFERENCES commerce_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commerce_chat_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  conversation_id BIGINT UNSIGNED NOT NULL,
  sender_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chat_messages_conversation (conversation_id, id),
  CONSTRAINT fk_chat_message_conversation FOREIGN KEY (conversation_id) REFERENCES commerce_chat_conversations(id),
  CONSTRAINT fk_chat_message_sender FOREIGN KEY (sender_id) REFERENCES commerce_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
