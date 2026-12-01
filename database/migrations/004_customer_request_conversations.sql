CREATE TABLE IF NOT EXISTS customer_request_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  delivery_request_id BIGINT UNSIGNED NULL,
  catering_inquiry_id BIGINT UNSIGNED NULL,
  sender ENUM('customer','owner') NOT NULL,
  message TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_delivery_request_messages (delivery_request_id, id),
  KEY idx_catering_inquiry_messages (catering_inquiry_id, id),
  CONSTRAINT fk_delivery_request_message FOREIGN KEY (delivery_request_id) REFERENCES customer_delivery_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_catering_inquiry_message FOREIGN KEY (catering_inquiry_id) REFERENCES catering_inquiries(id) ON DELETE CASCADE,
  CONSTRAINT chk_customer_request_message_target CHECK (
    (delivery_request_id IS NOT NULL AND catering_inquiry_id IS NULL)
    OR (delivery_request_id IS NULL AND catering_inquiry_id IS NOT NULL)
  )
);
