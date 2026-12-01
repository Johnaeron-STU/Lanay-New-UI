<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run the staging smoke check from the command line.\n");
}

try {
    $db = database();
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver !== 'mysql') {
        throw new RuntimeException('This smoke check requires a MySQL/MariaDB LANAY_DSN.');
    }

    $requiredTables = [
        'schema_migrations', 'categories', 'menu_items', 'dining_tables', 'staff', 'orders',
        'order_items', 'stock_items', 'menu_stock', 'stock_movements', 'bill_requests',
        'table_calls', 'discounts', 'payments', 'shifts', 'feedback', 'deliveries',
        'catering', 'customer_delivery_requests', 'catering_inquiries', 'catering_inquiry_items',
        'customer_request_messages', 'activity_log', 'settings',
    ];
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_values(array_diff($requiredTables, $tables));
    if ($missing) {
        throw new RuntimeException('Missing tables: ' . implode(', ', $missing) . '. Run php setup.php first.');
    }

    $migration = $db->query("SELECT 1 FROM schema_migrations WHERE migration_name = '000_initial_schema'")->fetchColumn();
    $cateringMigration = $db->query("SELECT 1 FROM schema_migrations WHERE migration_name = '002_unified_catering_queue'")->fetchColumn();
    $customerWorkflowMigration = $db->query("SELECT 1 FROM schema_migrations WHERE migration_name = '003_catering_menu_items_delivery_status'")->fetchColumn();
    $conversationMigration = $db->query("SELECT 1 FROM schema_migrations WHERE migration_name = '004_customer_request_conversations'")->fetchColumn();
    $cateringColumns = $db->query('SHOW COLUMNS FROM catering_inquiries')->fetchAll(PDO::FETCH_COLUMN);
    $deliveryStatus = $db->query("SHOW COLUMNS FROM customer_delivery_requests LIKE 'status'")->fetch();
    $categories = (int)$db->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $menuItems = (int)$db->query('SELECT COUNT(*) FROM menu_items')->fetchColumn();
    $activeTables = (int)$db->query('SELECT COUNT(*) FROM dining_tables WHERE is_active = 1')->fetchColumn();
    $staffAccounts = (int)$db->query('SELECT COUNT(*) FROM staff WHERE is_active = 1')->fetchColumn();
    $passwordHashes = (int)$db->query('SELECT COUNT(*) FROM staff WHERE is_active = 1 AND (password_hash LIKE \'$2y$%\' OR password_hash LIKE \'$argon2%\')')->fetchColumn();
    $recipes = (int)$db->query('SELECT COUNT(*) FROM menu_stock')->fetchColumn();

    if (!$migration || !$cateringMigration || !$customerWorkflowMigration || !$conversationMigration
        || !in_array('source', $cateringColumns, true)
        || !in_array('follow_up_notes', $cateringColumns, true) || $categories < 1 || $menuItems < 1
        || !is_array($deliveryStatus) || strpos($deliveryStatus['Type'], "'out_for_delivery'") === false
        || strpos($deliveryStatus['Type'], "'delivered'") === false
        || $activeTables < 1 || $staffAccounts < 1 || $staffAccounts !== $passwordHashes) {
        throw new RuntimeException('Schema/migrations, catalog, active tables, or staff password hashes are incomplete.');
    }

    fwrite(STDOUT, "MySQL staging smoke check passed.\n");
    fwrite(STDOUT, "Migration baseline, catering items and delivery states present; {$categories} categories, {$menuItems} menu items, {$activeTables} active tables, {$staffAccounts} hashed staff accounts, {$recipes} stock recipes.\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'MySQL staging smoke check failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
