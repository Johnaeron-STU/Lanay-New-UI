CREATE TABLE IF NOT EXISTS schema_migrations (
  migration_name VARCHAR(190) NOT NULL PRIMARY KEY,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  sort_order INT NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS menu_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  category_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  description TEXT NULL,
  price DECIMAL(10,2) NOT NULL,
  icon VARCHAR(50) NOT NULL DEFAULT 'utensils',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_menu_category_name (category_id, name),
  CONSTRAINT fk_menu_category FOREIGN KEY (category_id) REFERENCES categories(id),
  CONSTRAINT chk_menu_price CHECK (price >= 0)
);

CREATE TABLE IF NOT EXISTS dining_tables (
  id INT UNSIGNED NOT NULL PRIMARY KEY,
  seats INT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT chk_table_seats CHECK (seats > 0)
);

CREATE TABLE IF NOT EXISTS staff (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('waiter','kitchen','cashier','owner') NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  table_id INT UNSIGNED NOT NULL,
  status ENUM('new','preparing','ready','served','paid','cancelled','refunded') NOT NULL DEFAULT 'new',
  idempotency_key VARCHAR(100) NOT NULL UNIQUE,
  created_by BIGINT UNSIGNED NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_order_table FOREIGN KEY (table_id) REFERENCES dining_tables(id),
  CONSTRAINT fk_order_staff FOREIGN KEY (created_by) REFERENCES staff(id),
  CONSTRAINT chk_order_subtotal CHECK (subtotal >= 0)
);

CREATE TABLE IF NOT EXISTS order_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  menu_item_id BIGINT UNSIGNED NULL,
  item_name VARCHAR(160) NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  note VARCHAR(500) NULL,
  CONSTRAINT fk_order_item_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_order_item_menu FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE SET NULL,
  CONSTRAINT chk_order_item_quantity CHECK (quantity > 0),
  CONSTRAINT chk_order_item_price CHECK (unit_price >= 0)
);

CREATE TABLE IF NOT EXISTS stock_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  unit VARCHAR(30) NOT NULL,
  quantity DECIMAL(12,3) NOT NULL DEFAULT 0,
  minimum_quantity DECIMAL(12,3) NOT NULL DEFAULT 0,
  CONSTRAINT chk_stock_quantity CHECK (quantity >= 0)
);

CREATE TABLE IF NOT EXISTS menu_stock (
  menu_item_id BIGINT UNSIGNED NOT NULL,
  stock_item_id BIGINT UNSIGNED NOT NULL,
  quantity_per_item DECIMAL(12,3) NOT NULL,
  PRIMARY KEY (menu_item_id, stock_item_id),
  CONSTRAINT fk_recipe_menu FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_recipe_stock FOREIGN KEY (stock_item_id) REFERENCES stock_items(id),
  CONSTRAINT chk_recipe_quantity CHECK (quantity_per_item > 0)
);

CREATE TABLE IF NOT EXISTS stock_movements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  stock_item_id BIGINT UNSIGNED NOT NULL,
  quantity_change DECIMAL(12,3) NOT NULL,
  reason ENUM('restock','waste','order_deduction','adjustment') NOT NULL,
  reference VARCHAR(120) NULL,
  staff_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_movement_stock FOREIGN KEY (stock_item_id) REFERENCES stock_items(id),
  CONSTRAINT fk_movement_staff FOREIGN KEY (staff_id) REFERENCES staff(id)
);

CREATE TABLE IF NOT EXISTS bill_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  table_id INT UNSIGNED NOT NULL,
  status ENUM('open','served','closed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_bill_table FOREIGN KEY (table_id) REFERENCES dining_tables(id)
);

CREATE TABLE IF NOT EXISTS table_calls (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  table_id INT UNSIGNED NOT NULL,
  message VARCHAR(160) NOT NULL DEFAULT 'is calling a waiter',
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_call_table FOREIGN KEY (table_id) REFERENCES dining_tables(id)
);

CREATE TABLE IF NOT EXISTS discounts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  type ENUM('senior','pwd') NOT NULL,
  customer_name VARCHAR(120) NOT NULL,
  id_number VARCHAR(80) NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  staff_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_discount_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_discount_staff FOREIGN KEY (staff_id) REFERENCES staff(id)
);

CREATE TABLE IF NOT EXISTS payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  kind ENUM('sale','refund','void') NOT NULL,
  method ENUM('cash','gcash','card') NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  amount DECIMAL(10,2) NOT NULL,
  tendered DECIMAL(10,2) NOT NULL,
  change_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  reference_payment_id BIGINT UNSIGNED NULL,
  staff_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_order_payment_kind (order_id, kind),
  CONSTRAINT fk_payment_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_payment_original FOREIGN KEY (reference_payment_id) REFERENCES payments(id),
  CONSTRAINT fk_payment_staff FOREIGN KEY (staff_id) REFERENCES staff(id),
  CONSTRAINT chk_payment_amount CHECK (amount >= 0)
);

CREATE TABLE IF NOT EXISTS shifts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  staff_id BIGINT UNSIGNED NOT NULL,
  opening_float DECIMAL(10,2) NOT NULL,
  expected_cash DECIMAL(10,2) NOT NULL,
  counted_cash DECIMAL(10,2) NOT NULL,
  difference_amount DECIMAL(10,2) NOT NULL,
  closed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_shift_staff FOREIGN KEY (staff_id) REFERENCES staff(id)
);

CREATE TABLE IF NOT EXISTS feedback (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  table_id INT UNSIGNED NULL,
  customer_name VARCHAR(120) NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  comment TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_feedback_table FOREIGN KEY (table_id) REFERENCES dining_tables(id),
  CONSTRAINT chk_feedback_rating CHECK (rating BETWEEN 1 AND 5)
);

CREATE TABLE IF NOT EXISTS deliveries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  details TEXT NOT NULL,
  status ENUM('preparing','ready','delivered','cancelled') NOT NULL DEFAULT 'preparing',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS catering (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  client_name VARCHAR(120) NOT NULL,
  event_details VARCHAR(500) NOT NULL,
  status ENUM('inquiry','quote sent','deposit paid','confirmed','completed','cancelled') NOT NULL DEFAULT 'inquiry',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS customer_delivery_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_key VARCHAR(100) NOT NULL UNIQUE,
  customer_name VARCHAR(120) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  address VARCHAR(500) NOT NULL,
  items_json TEXT NOT NULL,
  status ENUM('pending','confirmed','preparing','ready','out_for_delivery','delivered','declined') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS catering_inquiries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_key VARCHAR(100) NOT NULL UNIQUE,
  source ENUM('online','staff') NOT NULL DEFAULT 'online',
  customer_name VARCHAR(120) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  event_date DATE NOT NULL,
  guest_count INT UNSIGNED NOT NULL,
  requirements TEXT NOT NULL,
  status ENUM('new','contacted','quoted','confirmed','declined','completed') NOT NULL DEFAULT 'new',
  follow_up_notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_catering_guest_count CHECK (guest_count BETWEEN 1 AND 10000)
);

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

CREATE TABLE IF NOT EXISTS activity_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  staff_id BIGINT UNSIGNED NULL,
  action VARCHAR(500) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_activity_staff FOREIGN KEY (staff_id) REFERENCES staff(id)
);

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
  setting_value VARCHAR(500) NOT NULL
);
