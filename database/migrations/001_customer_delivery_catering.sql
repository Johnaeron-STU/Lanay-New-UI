CREATE TABLE IF NOT EXISTS customer_delivery_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_key VARCHAR(100) NOT NULL UNIQUE,
  customer_name VARCHAR(120) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  address VARCHAR(500) NOT NULL,
  items_json TEXT NOT NULL,
  status ENUM('pending','confirmed','preparing','ready','completed','declined') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS catering_inquiries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_key VARCHAR(100) NOT NULL UNIQUE,
  customer_name VARCHAR(120) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  event_date DATE NOT NULL,
  guest_count INT UNSIGNED NOT NULL,
  requirements TEXT NOT NULL,
  status ENUM('pending','contacted','quoted','confirmed','completed','declined') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_catering_guest_count CHECK (guest_count BETWEEN 1 AND 10000)
);
