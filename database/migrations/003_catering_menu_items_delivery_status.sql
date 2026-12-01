CREATE TABLE IF NOT EXISTS catering_inquiry_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  catering_inquiry_id BIGINT UNSIGNED NOT NULL,
  menu_item_id BIGINT UNSIGNED NULL,
  item_name VARCHAR(160) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  CONSTRAINT fk_catering_item_inquiry FOREIGN KEY (catering_inquiry_id) REFERENCES catering_inquiries(id) ON DELETE CASCADE,
  CONSTRAINT fk_catering_item_menu FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE SET NULL,
  CONSTRAINT chk_catering_item_quantity CHECK (quantity BETWEEN 1 AND 10000),
  UNIQUE KEY uq_catering_item_menu (catering_inquiry_id, menu_item_id)
);

ALTER TABLE customer_delivery_requests
  MODIFY COLUMN status ENUM('pending','confirmed','preparing','ready','out_for_delivery','delivered','declined','completed') NOT NULL DEFAULT 'pending';

UPDATE customer_delivery_requests SET status = 'delivered' WHERE status = 'completed';

ALTER TABLE customer_delivery_requests
  MODIFY COLUMN status ENUM('pending','confirmed','preparing','ready','out_for_delivery','delivered','declined') NOT NULL DEFAULT 'pending';
