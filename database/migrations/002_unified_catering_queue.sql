SET @lanay_has_catering_source = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'catering_inquiries' AND COLUMN_NAME = 'source'
);
SET @lanay_sql = IF(
  @lanay_has_catering_source = 0,
  'ALTER TABLE catering_inquiries ADD COLUMN source ENUM(''online'',''staff'') NOT NULL DEFAULT ''online'' AFTER request_key',
  'SELECT 1'
);
PREPARE lanay_migration_stmt FROM @lanay_sql;
EXECUTE lanay_migration_stmt;
DEALLOCATE PREPARE lanay_migration_stmt;

SET @lanay_has_catering_notes = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'catering_inquiries' AND COLUMN_NAME = 'follow_up_notes'
);
SET @lanay_sql = IF(
  @lanay_has_catering_notes = 0,
  'ALTER TABLE catering_inquiries ADD COLUMN follow_up_notes TEXT NULL AFTER requirements',
  'SELECT 1'
);
PREPARE lanay_migration_stmt FROM @lanay_sql;
EXECUTE lanay_migration_stmt;
DEALLOCATE PREPARE lanay_migration_stmt;

ALTER TABLE catering_inquiries
  MODIFY COLUMN status ENUM('pending','new','contacted','quoted','confirmed','declined','completed') NOT NULL DEFAULT 'new';

UPDATE catering_inquiries SET status = 'new' WHERE status = 'pending';

ALTER TABLE catering_inquiries
  MODIFY COLUMN status ENUM('new','contacted','quoted','confirmed','declined','completed') NOT NULL DEFAULT 'new';
