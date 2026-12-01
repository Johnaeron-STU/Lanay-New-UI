<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run setup from the command line: php setup.php\n");
}

function execute_sql_file(PDO $db, string $path): void
{
    $sql = file_get_contents($path);
    if ($sql === false) {
        throw new RuntimeException('Could not read SQL file: ' . basename($path));
    }
    foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($sql)) ?: [] as $statement) {
        if (trim($statement) !== '') {
            $db->exec($statement);
        }
    }
}

function migrate_database(PDO $db): void
{
    $db->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            migration_name VARCHAR(190) NOT NULL PRIMARY KEY,
            applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );
    $check = $db->prepare('SELECT 1 FROM schema_migrations WHERE migration_name = ?');
    $record = $db->prepare('INSERT INTO schema_migrations (migration_name) VALUES (?)');

    $check->execute(['000_initial_schema']);
    if (!$check->fetchColumn()) {
        execute_sql_file($db, __DIR__ . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
        $record->execute(['000_initial_schema']);
    }

    $migrationDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
    $migrations = glob($migrationDirectory . DIRECTORY_SEPARATOR . '*.sql') ?: [];
    sort($migrations, SORT_STRING);
    foreach ($migrations as $path) {
        $name = basename($path, '.sql');
        if (!preg_match('/^\d{3}_[a-z0-9_-]+$/', $name)) {
            throw new RuntimeException('Invalid migration filename: ' . basename($path));
        }
        $check->execute([$name]);
        if ($check->fetchColumn()) {
            continue;
        }
        execute_sql_file($db, $path);
        $record->execute([$name]);
        fwrite(STDOUT, "Applied migration {$name}.\n");
    }
}

try {
    $db = database();
    migrate_database($db);
    execute_sql_file($db, __DIR__ . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'seed.sql');

    $accounts = [
        ['Owner', 'OWNER', 'owner'],
        ['Waiter', 'WAITER', 'waiter'],
        ['Kitchen', 'KITCHEN', 'kitchen'],
        ['Cashier', 'CASHIER', 'cashier'],
    ];
    $exists = $db->prepare('SELECT id FROM staff WHERE email = ?');
    $insert = $db->prepare('INSERT INTO staff (name,email,password_hash,role) VALUES (?,?,?,?)');
    foreach ($accounts as [$name, $prefix, $role]) {
        $email = app_config('LANAY_' . $prefix . '_EMAIL', strtolower($role) . '@lanay.local');
        $password = app_config('LANAY_' . $prefix . '_PASSWORD');
        if (!is_string($password) || strlen($password) < 12 || str_starts_with($password, 'REPLACE_')) {
            throw new RuntimeException('Set a unique LANAY_' . $prefix . '_PASSWORD of at least 12 characters in .env before setup.');
        }
        $exists->execute([$email]);
        if (!$exists->fetchColumn()) {
            $insert->execute([$name, $email, password_hash((string)$password, PASSWORD_DEFAULT), $role]);
        }
    }
    fwrite(STDOUT, "Lanay database migrations and catalog seed are ready.\n");
    fwrite(STDOUT, "No orders, payments, customer records or sample deliveries are created by setup.\n");
    fwrite(STDOUT, "Initial staff accounts were added only if their email did not already exist.\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Setup failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
