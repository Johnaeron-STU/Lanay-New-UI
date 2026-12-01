<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lanay-api-' . bin2hex(random_bytes(6)) . '.sqlite';
$dsn = 'sqlite:' . $databaseFile;
$db = new PDO($dsn, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('PRAGMA foreign_keys = ON');

$schema = file_get_contents($root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
$seed = file_get_contents($root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'seed.sql');
if ($schema === false || $seed === false) {
    throw new RuntimeException('Could not read the database schema or seed.');
}
$schema = str_replace([
    'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
    'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
    'INT UNSIGNED NOT NULL PRIMARY KEY',
], [
    'INTEGER PRIMARY KEY AUTOINCREMENT',
    'INTEGER PRIMARY KEY AUTOINCREMENT',
    'INTEGER PRIMARY KEY',
], $schema);
$schema = preg_replace('/\b(?:BIGINT|INT) UNSIGNED\b/', 'INTEGER', $schema) ?? $schema;
$schema = preg_replace('/TINYINT(?:\(1\))? UNSIGNED|TINYINT\(1\)/', 'INTEGER', $schema) ?? $schema;
$schema = preg_replace('/DECIMAL\(\d+,\d+\)/', 'REAL', $schema) ?? $schema;
$schema = preg_replace('/ENUM\([^)]*\)/', 'TEXT', $schema) ?? $schema;
$schema = preg_replace('/UNIQUE KEY \w+ \(([^)]*)\)/', 'UNIQUE ($1)', $schema) ?? $schema;
$schema = preg_replace('/,\s*KEY \w+ \([^)]*\)/', '', $schema) ?? $schema;
$schema = str_replace(' ON UPDATE CURRENT_TIMESTAMP', '', $schema);
foreach (explode(';', $schema) as $statement) {
    if (trim($statement) !== '') $db->exec($statement);
}
$seed = str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $seed);
foreach (explode(';', $seed) as $statement) {
    if (trim($statement) !== '') $db->exec($statement);
}
$staff = $db->prepare('INSERT INTO staff (name,email,password_hash,role) VALUES (?,?,?,?)');
foreach ([
    ['Test Owner', 'owner@example.test', 'owner', 'Owner-Test-Pass-2026'],
    ['Test Waiter', 'waiter@example.test', 'waiter', 'Waiter-Test-Pass-2026'],
    ['Test Kitchen', 'kitchen@example.test', 'kitchen', 'Kitchen-Test-Pass-2026'],
    ['Test Cashier', 'cashier@example.test', 'cashier', 'Cashier-Test-Pass-2026'],
] as [$name, $email, $role, $password]) {
    $staff->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
}

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$socket) throw new RuntimeException('Could not select a test port: ' . $error);
$address = stream_socket_get_name($socket, false);
fclose($socket);
$port = (int)substr(strrchr($address, ':'), 1);
$baseUrl = 'http://127.0.0.1:' . $port . '/api.php';
$errorLog = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lanay-api-' . bin2hex(random_bytes(6)) . '.log';
$GLOBALS['lanay_test_error_log'] = $errorLog;
$environmentFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lanay-api-' . bin2hex(random_bytes(6)) . '.env';
file_put_contents($environmentFile, "# Isolated test configuration\n");
putenv('LANAY_ENV_FILE=' . $environmentFile);
$environment = getenv();
$environment['LANAY_DSN'] = $dsn;
$environment['LANAY_DB_USER'] = '';
$environment['LANAY_DB_PASSWORD'] = '';
$environment['LANAY_ENVIRONMENT'] = 'testing';
$environment['LANAY_SESSION_SECURE'] = '0';
$environment['LANAY_ENV_FILE'] = $environmentFile;
$pipes = [];
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root], [
    0 => ['file', 'NUL', 'r'],
    1 => ['file', 'NUL', 'a'],
    2 => ['file', $errorLog, 'a'],
], $pipes, $root, $environment);
if (!is_resource($server)) throw new RuntimeException('Could not start the PHP API test server.');

$assertions = 0;
$request = static function (string $action, ?array $payload = null, ?array $auth = null, bool $public = false) use ($baseUrl, &$assertions, &$pipes, &$server): array {
    $method = $payload === null ? 'GET' : 'POST';
    $query = $baseUrl . '?action=' . rawurlencode($action);
    if ($public) $query .= '&public=1';
    $headers = ['Accept: application/json'];
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        $headers[] = 'Origin: ' . dirname($baseUrl);
    }
    if ($auth && $auth['cookie'] !== '') $headers[] = 'Cookie: ' . $auth['cookie'];
    if ($auth && !empty($auth['csrf'])) $headers[] = 'X-CSRF-Token: ' . $auth['csrf'];
    $context = stream_context_create(['http' => [
        'method' => $method, 'header' => implode("\r\n", $headers),
        'content' => $payload === null ? '' : json_encode($payload),
        'ignore_errors' => true, 'timeout' => 5,
    ]]);
    $body = @file_get_contents($query, false, $context);
    if ($body === false) {
        $status = proc_get_status($server);
        $details = @file_get_contents($GLOBALS['lanay_test_error_log']) ?: '';
        throw new RuntimeException('Request failed for ' . $action . '; server running=' . (int)$status['running'] . '; ' . $details);
    }
    $status = 0;
    foreach ($http_response_header as $header) {
        if (preg_match('/^HTTP\/\S+ (\d+)/', $header, $matches)) $status = (int)$matches[1];
        if (stripos($header, 'Set-Cookie:') === 0 && $auth !== null) {
            $auth['cookie'] = trim(explode(';', substr($header, strlen('Set-Cookie:')))[0]);
        }
    }
    $result = json_decode($body, true);
    if (!is_array($result)) throw new RuntimeException('Invalid JSON response for ' . $action . ': ' . $body);
    $result['_status'] = $status;
    if ($auth !== null) $result['_cookie'] = $auth['cookie'] ?? '';
    $assertions++;
    return $result;
};
$check = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    echo "PASS: " . $message . PHP_EOL;
};
require_once $root . DIRECTORY_SEPARATOR . 'config.php';
$_SERVER['SCRIPT_NAME'] = '/restaurant/api.php';
$check(app_base_path() === '/restaurant/', 'PHP derives the correct subdirectory cookie path');
$_SERVER['SCRIPT_NAME'] = '/api.php';
$check(app_base_path() === '/', 'PHP derives the root-domain cookie path');
$_SERVER['HTTPS'] = 'on';
unset($_SERVER['REQUEST_SCHEME']);
$check(request_uses_https(), 'HTTPS is detected from the web server request');
$_SERVER['HTTPS'] = 'off';
$_SERVER['REQUEST_SCHEME'] = 'https';
$check(request_uses_https(), 'HTTPS is detected from the request scheme');
unset($_SERVER['HTTPS'], $_SERVER['REQUEST_SCHEME']);
$priorConfig = [];
foreach (['LANAY_ENVIRONMENT', 'LANAY_DSN', 'LANAY_DB_USER', 'LANAY_DB_PASSWORD'] as $key) {
    $priorConfig[$key] = getenv($key);
}
putenv('LANAY_ENVIRONMENT=production');
foreach (['LANAY_DSN', 'LANAY_DB_USER', 'LANAY_DB_PASSWORD'] as $key) {
    putenv($key);
}
try {
    database();
    $productionConfigRejected = false;
} catch (RuntimeException $error) {
    $productionConfigRejected = str_contains($error->getMessage(), 'Production requires');
} finally {
    foreach ($priorConfig as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
}
$check($productionConfigRejected, 'production database config refuses missing credentials without connecting');
$check((int)$db->query('SELECT COUNT(*) FROM menu_stock')->fetchColumn() === 0, 'production catalog seed does not invent stock recipes');
$check((float)$db->query('SELECT SUM(quantity) FROM stock_items')->fetchColumn() === 0.0, 'production catalog seed starts with zero on-hand inventory');
$check((int)$db->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0
    && (int)$db->query('SELECT COUNT(*) FROM payments')->fetchColumn() === 0
    && (int)$db->query('SELECT COUNT(*) FROM deliveries')->fetchColumn() === 0
    && (int)$db->query('SELECT COUNT(*) FROM catering')->fetchColumn() === 0,
    'production seed excludes demo operational records');

$login = static function (string $email, string $password) use ($request): array {
    $result = $request('login', ['email' => $email, 'password' => $password], ['cookie' => '', 'csrf' => '']);
    if ($result['_status'] !== 200) throw new RuntimeException('Login failed for ' . $email . ': ' . json_encode($result));
    return ['cookie' => $result['_cookie'], 'csrf' => $result['csrf'], 'staff' => $result['staff']];
};

try {
    $started = false;
    for ($i = 0; $i < 50; $i++) {
        $probe = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
        if ($probe) {
            fclose($probe);
            $started = true;
            break;
        }
        usleep(100000);
    }
    if (!$started) throw new RuntimeException('PHP API test server did not start.');

    $invalidLogin = $request('login', ['email' => 'waiter@example.test', 'password' => 'wrong'], ['cookie' => '', 'csrf' => '']);
    $check($invalidLogin['_status'] === 401, 'authentication rejects an incorrect password');
    $unauthenticated = $request('bootstrap');
    $check($unauthenticated['_status'] === 401, 'staff data requires an authenticated session');
    $customerBootstrap = $request('bootstrap', null, null, true);
    $check($customerBootstrap['_status'] === 200 && count($customerBootstrap['MENU']) > 0 && !isset($customerBootstrap['T']), 'public bootstrap exposes the menu without staff records');
    $customerMenuItem = (int)$db->query("SELECT id FROM menu_items WHERE name = 'California Maki'")->fetchColumn();
    $wrongOrderMode = $request('order', [
        'mode' => 'delivery', 'table' => 4, 'items' => [['id' => $customerMenuItem, 'quantity' => 1]],
        'idempotencyKey' => 'public-delivery-as-table-order',
    ], null, true);
    $missingOrderMode = $request('order', [
        'table' => 4, 'items' => [['id' => $customerMenuItem, 'quantity' => 1]],
        'idempotencyKey' => 'public-missing-order-mode',
    ], null, true);
    $missingDineInTable = $request('order', [
        'mode' => 'dine_in', 'table' => 999, 'items' => [['id' => $customerMenuItem, 'quantity' => 1]],
        'idempotencyKey' => 'public-invalid-dine-in-table',
    ], null, true);
    $check($wrongOrderMode['_status'] === 400 && $missingOrderMode['_status'] === 400
        && $missingDineInTable['_status'] === 400
        && (int)$db->query("SELECT COUNT(*) FROM orders WHERE idempotency_key IN ('public-delivery-as-table-order','public-missing-order-mode','public-invalid-dine-in-table')")->fetchColumn() === 0,
        'public table orders require explicit Dine in mode and a valid table');
    $customerOrder = $request('order', [
        'mode' => 'dine_in', 'table' => 4, 'items' => [['id' => $customerMenuItem, 'quantity' => 1]],
        'idempotencyKey' => 'public-customer-order',
    ], null, true);
    $check($customerOrder['_status'] === 201, 'unauthenticated customer can place a Dine in order for a valid table');
    $invalidCustomerBootstrap = $request('bootstrap', null, null, true);
    $check($invalidCustomerBootstrap['_status'] === 200, 'public bootstrap remains available without a dining table');
    $call = $request('call', ['table' => 1], null, true);
    $duplicateCall = $request('call', ['table' => 1], null, true);
    $bill = $request('bill', ['table' => 1], null, true);
    $feedback = $request('feedback', [
        'table' => 1, 'name' => 'Guest', 'rating' => 5, 'comment' => 'Great service',
    ], null, true);
    $check($call['_status'] === 200 && $duplicateCall['_status'] === 200
        && (int)$db->query("SELECT COUNT(*) FROM table_calls WHERE table_id = 1 AND status = 'open'")->fetchColumn() === 1,
        'customer waiter calls are accepted and duplicate open calls are suppressed');
    $check($bill['_status'] === 200 && (int)$db->query("SELECT COUNT(*) FROM bill_requests WHERE table_id = 1 AND status = 'open'")->fetchColumn() === 1,
        'customer bill requests are recorded once per open table request');
    $check($feedback['_status'] === 201 && (int)$db->query('SELECT COUNT(*) FROM feedback')->fetchColumn() === 1,
        'customer feedback is recorded against a valid table');
    $invalidFeedback = $request('feedback', ['table' => 1, 'rating' => 6], null, true);
    $check($invalidFeedback['_status'] === 400, 'customer feedback rejects out-of-range ratings');
    $invalidDeliveryPhone = $request('customer-delivery', [
        'mode' => 'delivery', 'name' => 'Customer', 'phone' => 'not a phone', 'address' => '123 Sample Street',
        'items' => [['id' => $customerMenuItem, 'quantity' => 1]], 'requestKey' => 'delivery-invalid-phone',
    ], null, true);
    $check($invalidDeliveryPhone['_status'] === 400, 'public delivery requests validate phone numbers');
    $invalidDeliveryItems = $request('customer-delivery', [
        'mode' => 'delivery', 'name' => 'Customer', 'phone' => '+1 555 123 4567', 'address' => '123 Sample Street',
        'items' => [], 'requestKey' => 'delivery-empty-items',
    ], null, true);
    $check($invalidDeliveryItems['_status'] === 400, 'public delivery requests require menu items');
    $db->prepare('UPDATE menu_items SET is_available = 0 WHERE id = ?')->execute([$customerMenuItem]);
    $soldOutDeliveryItem = $request('customer-delivery', [
        'mode' => 'delivery', 'name' => 'Customer', 'phone' => '5551234567', 'address' => '123 Sample Street',
        'items' => [['id' => $customerMenuItem, 'quantity' => 1]], 'requestKey' => 'delivery-sold-out-item',
    ], null, true);
    $db->prepare('UPDATE menu_items SET is_available = 1 WHERE id = ?')->execute([$customerMenuItem]);
    $check($soldOutDeliveryItem['_status'] === 409, 'public delivery requests reject sold-out menu items');
    $deliveryPayload = [
        'mode' => 'delivery', 'name' => 'Customer One', 'phone' => '+1 (555) 123-4567', 'address' => '123 Sample Street, Unit 4',
        'items' => [['id' => $customerMenuItem, 'quantity' => 2]], 'requestKey' => 'delivery-valid-request',
    ];
    $deliveryRequest = $request('customer-delivery', $deliveryPayload, null, true);
    $duplicateDelivery = $request('customer-delivery', $deliveryPayload, null, true);
    $declinedDeliveryPayload = array_replace($deliveryPayload, ['requestKey' => 'delivery-decline-request']);
    $declinedDeliveryRequest = $request('customer-delivery', $declinedDeliveryPayload, null, true);
    $check($deliveryRequest['_status'] === 201 && $duplicateDelivery['duplicate'] === true && $duplicateDelivery['id'] === $deliveryRequest['id'], 'public delivery requests persist with duplicate-submit protection');
    $customerDeliveryData = $request('customer-request-data', [
        'deliveryKeys' => [$deliveryPayload['requestKey']], 'cateringKeys' => [],
    ], null, true);
    $check($customerDeliveryData['_status'] === 200 && count($customerDeliveryData['delivery']) === 1
        && $customerDeliveryData['delivery'][0]['requestKey'] === $deliveryPayload['requestKey'],
        'customers can retrieve only requests addressed by their private request key');
    $unauthorizedDeliveryManagement = $request('delivery-request-status', ['id' => $deliveryRequest['id'], 'status' => 'confirmed'], null, true);
    $unauthorizedCateringManagement = $request('catering-inquiry-update', ['id' => 1, 'status' => 'contacted'], null, true);
    $missingDeliveryMode = $request('customer-delivery', [
        'name' => 'Customer', 'phone' => '5551234567', 'address' => '123 Sample Street',
        'items' => [['id' => $customerMenuItem, 'quantity' => 1]], 'requestKey' => 'delivery-missing-mode',
    ], null, true);
    $wrongDeliveryMode = $request('customer-delivery', [
        'mode' => 'dine_in', 'name' => 'Customer', 'phone' => '5551234567', 'address' => '123 Sample Street',
        'items' => [['id' => $customerMenuItem, 'quantity' => 1]], 'requestKey' => 'delivery-wrong-mode',
    ], null, true);
    $check($unauthorizedDeliveryManagement['_status'] === 401 && $unauthorizedCateringManagement['_status'] === 401
        && $missingDeliveryMode['_status'] === 400 && $wrongDeliveryMode['_status'] === 400
        && (int)$db->query("SELECT COUNT(*) FROM customer_delivery_requests WHERE request_key IN ('delivery-missing-mode','delivery-wrong-mode')")->fetchColumn() === 0,
        'public request routes enforce delivery mode and reject owner-only management');
    $invalidCateringDate = $request('catering-inquiry', [
        'name' => 'Customer', 'phone' => '5551234567', 'eventDate' => 'not-a-date',
        'guestCount' => 25, 'requirements' => 'Family event', 'requestKey' => 'catering-invalid-date',
    ], null, true);
    $check($invalidCateringDate['_status'] === 400, 'catering inquiries validate event dates');
    $invalidCateringGuests = $request('catering-inquiry', [
        'name' => 'Customer', 'phone' => '5551234567', 'eventDate' => date('Y-m-d', strtotime('+30 days')),
        'guestCount' => 0, 'requirements' => 'Family event', 'requestKey' => 'catering-invalid-guests',
    ], null, true);
    $check($invalidCateringGuests['_status'] === 400, 'catering inquiries reject invalid guest counts');
    $missingCateringItems = $request('catering-inquiry', [
        'name' => 'Customer', 'phone' => '5551234567', 'eventDate' => date('Y-m-d', strtotime('+30 days')),
        'guestCount' => 40, 'requirements' => 'Family event', 'requestKey' => 'catering-missing-items',
    ], null, true);
    $invalidCateringItem = $request('catering-inquiry', [
        'name' => 'Customer', 'phone' => '5551234567', 'eventDate' => date('Y-m-d', strtotime('+30 days')),
        'guestCount' => 40, 'requirements' => 'Family event', 'items' => [['id' => 999999, 'quantity' => 1]],
        'requestKey' => 'catering-invalid-item',
    ], null, true);
    $check($missingCateringItems['_status'] === 400 && $invalidCateringItem['_status'] === 409,
        'catering quote applications require valid, available menu items');
    $cateringPayload = [
        'name' => 'Catering Customer', 'phone' => '5551234567', 'eventDate' => date('Y-m-d', strtotime('+30 days')),
        'guestCount' => 40, 'requirements' => '<script>alert(1)</script>',
        'items' => [['id' => $customerMenuItem, 'quantity' => 20]],
        'requestKey' => 'catering-valid-inquiry',
    ];
    $cateringInquiry = $request('catering-inquiry', $cateringPayload, null, true);
    $duplicateCatering = $request('catering-inquiry', $cateringPayload, null, true);
    $check($cateringInquiry['_status'] === 201 && $duplicateCatering['duplicate'] === true, 'public catering inquiries persist with duplicate-submit protection');
    $cateringCustomerReply = $request('customer-request-reply', [
        'type' => 'catering', 'requestKey' => $cateringPayload['requestKey'], 'message' => 'Can you share menu options?',
    ], null, true);
    $check($cateringCustomerReply['_status'] === 201, 'customers can reply within their catering inquiry');
    $secondCateringPayload = [
        'name' => 'Second Event Customer', 'phone' => '5557654321', 'eventDate' => date('Y-m-d', strtotime('+60 days')),
        'guestCount' => 60, 'requirements' => 'Separate event', 'items' => [['id' => $customerMenuItem, 'quantity' => 30]],
        'requestKey' => 'catering-second-event',
    ];
    $secondCateringInquiry = $request('catering-inquiry', $secondCateringPayload, null, true);
    $check($cateringInquiry['_status'] === 201 && $duplicateCatering['duplicate'] === true
        && $secondCateringInquiry['_status'] === 201 && $secondCateringInquiry['id'] !== $cateringInquiry['id']
        && (int)$db->query("SELECT quantity FROM catering_inquiry_items WHERE catering_inquiry_id = " . (int)$cateringInquiry['id'])->fetchColumn() === 20
        && $db->query("SELECT source FROM catering_inquiries WHERE id = " . (int)$cateringInquiry['id'])->fetchColumn() === 'online',
        'catering quote requests save menu quantities, deduplicate retries, and allow separate events');
    $customerCateringBootstrap = $request('bootstrap', null, null, true);
    $check(strpos(json_encode($customerCateringBootstrap), 'cateringInquiries') === false,
        'public bootstrap does not expose customer catering inquiries');
    $publicStaffAction = $request('staff-create', [
        'name' => 'Injected Owner', 'email' => 'unexpected@example.test',
        'password' => 'NotARealPassword-123', 'role' => 'owner',
    ], null, true);
    $check($publicStaffAction['_status'] === 401, 'public routes cannot create staff accounts');
    $waiter = $login('waiter@example.test', 'Waiter-Test-Pass-2026');
    $check($waiter['staff']['role'] === 'waiter', 'authenticated session carries the server-side role');
    $waiterBootstrap = $request('bootstrap', null, $waiter);
    $check($waiterBootstrap['_status'] === 200 && $waiterBootstrap['T']['staff'] === []
        && $waiterBootstrap['T']['deliveryRequests'] === [] && $waiterBootstrap['T']['cateringInquiries'] === []
        && (float)$waiterBootstrap['T']['sales'] === 0.0,
        'staff bootstrap limits owner-only contact and sales data by role');
    $waiterCateringUpdate = $request('catering-inquiry-update', [
        'id' => $cateringInquiry['id'], 'status' => 'confirmed',
    ], $waiter);
    $check($waiterCateringUpdate['_status'] === 403
        && $db->query('SELECT status FROM catering_inquiries WHERE id = ' . (int)$cateringInquiry['id'])->fetchColumn() === 'new',
        'waiters cannot edit Owner catering inquiry status or notes');
    $denied = $request('payment', ['orderId' => 1], $waiter);
    $check($denied['_status'] === 403, 'role authorization blocks waiter payment access');
    $badCsrf = $request('move', ['from' => 1, 'to' => 2], ['cookie' => $waiter['cookie'], 'csrf' => 'invalid']);
    $check($badCsrf['_status'] === 403, 'authenticated mutations require the session CSRF token');
    $unauthorizedRequestMessage = $request('customer-request-message', [
        'type' => 'delivery', 'id' => $deliveryRequest['id'], 'message' => 'Unauthorized reply',
    ], $waiter);
    $check($unauthorizedRequestMessage['_status'] === 403, 'only owners can message customers from request management');

    $menu = $db->query("SELECT id FROM menu_items WHERE name = 'Salmon Sushi'")->fetchColumn();
    $salmonStockId = (int)$db->query("SELECT id FROM stock_items WHERE name = 'Salmon'")->fetchColumn();
    $db->prepare('UPDATE stock_items SET quantity = ? WHERE id = ?')->execute([5, $salmonStockId]);
    $db->prepare('INSERT INTO menu_stock (menu_item_id,stock_item_id,quantity_per_item) VALUES (?,?,?)')
        ->execute([(int)$menu, $salmonStockId, 0.04]);
    $stockBefore = (float)$db->query("SELECT quantity FROM stock_items WHERE name = 'Salmon'")->fetchColumn();
    $orderRequest = [
        'table' => 1,
        'items' => [['id' => (int)$menu, 'quantity' => 1]],
        'idempotencyKey' => 'test-order-once-1',
    ];
    $invalidTable = $request('order', [
        'table' => 999, 'items' => [['id' => (int)$menu, 'quantity' => 1]], 'idempotencyKey' => 'invalid-table-test',
    ], $waiter);
    $check($invalidTable['_status'] === 400, 'orders cannot reference an unconfigured table');
    $created = $request('order', $orderRequest, $waiter);
    $check($created['_status'] === 201, 'valid order placement succeeds');
    $duplicate = $request('order', $orderRequest, $waiter);
    $check($duplicate['duplicate'] === true && $duplicate['id'] === $created['id'], 'duplicate submission returns the original order');
    $orderCount = (int)$db->query("SELECT COUNT(*) FROM orders WHERE idempotency_key = 'test-order-once-1'")->fetchColumn();
    $stockAfter = (float)$db->query("SELECT quantity FROM stock_items WHERE name = 'Salmon'")->fetchColumn();
    $check($orderCount === 1 && abs(($stockBefore - $stockAfter) - 0.04) < 0.0001, 'recipe stock is deducted once for an idempotent order');

    $db->exec("UPDATE stock_items SET quantity = 0.01 WHERE name = 'Salmon'");
    $insufficientStock = $request('order', [
        'table' => 1, 'items' => [['id' => (int)$menu, 'quantity' => 1]], 'idempotencyKey' => 'low-stock-test',
    ], $waiter);
    $failedOrderCount = (int)$db->query("SELECT COUNT(*) FROM orders WHERE idempotency_key = 'low-stock-test'")->fetchColumn();
    $check($insufficientStock['_status'] === 409 && $failedOrderCount === 0, 'orders exceeding recipe stock are rejected atomically');
    $db->exec("UPDATE stock_items SET quantity = 5 WHERE name = 'Salmon'");

    $db->prepare('UPDATE menu_items SET is_available = 0 WHERE id = ?')->execute([$menu]);
    $soldOut = $request('order', [
        'table' => 1, 'items' => [['id' => (int)$menu, 'quantity' => 1]], 'idempotencyKey' => 'sold-out-test',
    ], $waiter);
    $check($soldOut['_status'] === 409, 'sold-out items are rejected by the server');
    $db->prepare('UPDATE menu_items SET is_available = 1 WHERE id = ?')->execute([$menu]);

    $badState = $request('status', ['orderId' => $created['id'], 'status' => 'preparing'], $waiter);
    $check($badState['_status'] === 409, 'invalid order state transitions are rejected');
    $kitchen = $login('kitchen@example.test', 'Kitchen-Test-Pass-2026');
    $movingDenied = $request('move', ['from' => 1, 'to' => 2], $kitchen);
    $check($movingDenied['_status'] === 403, 'role authorization blocks kitchen table moves');
    $unauthorizedPrice = $request('menu-update', ['id' => (int)$menu, 'available' => false, 'price' => 1], $kitchen);
    $menuPrice = (float)$db->query('SELECT price FROM menu_items WHERE id = ' . (int)$menu)->fetchColumn();
    $check($unauthorizedPrice['_status'] === 403 && $menuPrice === 335.0, 'unauthorized combined menu updates do not partially change availability or price');
    $kitchenSoldOut = $request('menu-update', ['id' => (int)$menu, 'available' => false], $kitchen);
    $kitchenAvailability = (int)$db->query('SELECT is_available FROM menu_items WHERE id = ' . (int)$menu)->fetchColumn();
    $kitchenRestore = $request('menu-update', ['id' => (int)$menu, 'available' => true], $kitchen);
    $check($kitchenSoldOut['_status'] === 200 && $kitchenAvailability === 0 && $kitchenRestore['_status'] === 200,
        'kitchen can toggle item availability without changing menu pricing');
    $preparing = $request('status', ['orderId' => $created['id'], 'status' => 'preparing'], $kitchen);
    $ready = $request('status', ['orderId' => $created['id'], 'status' => 'ready'], $kitchen);
    $check($preparing['_status'] === 200 && $ready['_status'] === 200, 'kitchen can advance an order through valid states');
    $stockBeforeWaste = (float)$db->query("SELECT quantity FROM stock_items WHERE name = 'Salmon'")->fetchColumn();
    $missingWasteReason = $request('waste', ['stock' => 'Salmon', 'amount' => 0.25], $kitchen);
    $check($missingWasteReason['_status'] === 400
        && (float)$db->query("SELECT quantity FROM stock_items WHERE name = 'Salmon'")->fetchColumn() === $stockBeforeWaste,
        'invalid waste entries do not change inventory');
    $excessWaste = $request('waste', ['stock' => 'Salmon', 'amount' => 999, 'reason' => 'test'], $kitchen);
    $check($excessWaste['_status'] === 409
        && (float)$db->query("SELECT quantity FROM stock_items WHERE name = 'Salmon'")->fetchColumn() === $stockBeforeWaste,
        'kitchen waste cannot exceed stock on hand or partially alter inventory');
    $waste = $request('waste', ['stock' => 'Salmon', 'amount' => 0.5, 'reason' => 'Test waste'], $kitchen);
    $wasteMovement = (float)$db->query("SELECT quantity_change FROM stock_movements WHERE reason = 'waste' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $check($waste['_status'] === 200 && abs($wasteMovement + 0.5) < 0.0001, 'kitchen can record a stock waste movement');
    $served = $request('status', ['orderId' => $created['id'], 'status' => 'served'], $waiter);
    $check($served['_status'] === 200, 'waiter can mark a ready order served');

    $cashier = $login('cashier@example.test', 'Cashier-Test-Pass-2026');
    $underpaid = $request('payment', [
        'orderId' => $created['id'], 'method' => 'cash', 'discountType' => 'none', 'tendered' => 100,
    ], $cashier);
    $check($underpaid['_status'] === 422, 'cash payments reject insufficient tender');
    $payment = $request('payment', [
        'orderId' => $created['id'], 'method' => 'cash', 'discountType' => 'senior',
        'customerName' => 'Test Guest', 'idNumber' => 'ID-123', 'tendered' => 500,
    ], $cashier);
    $check($payment['_status'] === 201 && (float)$payment['discount'] === 67.0 && (float)$payment['due'] === 268.0 && (float)$payment['change'] === 232.0, 'cashier payment applies the 20% discount and calculates change');
    $duplicatePayment = $request('payment', [
        'orderId' => $created['id'], 'method' => 'cash', 'discountType' => 'none', 'tendered' => 500,
    ], $cashier);
    $check($duplicatePayment['_status'] === 409, 'an order cannot receive a second sale transaction');
    $discountCount = (int)$db->query("SELECT COUNT(*) FROM discounts WHERE order_id = " . (int)$created['id'])->fetchColumn();
    $check($discountCount === 1, 'discount evidence is recorded with the payment');
    $refund = $request('refund', ['orderId' => $created['id']], $cashier);
    $check($refund['_status'] === 200, 'cashier can record a refund without mutating the sale');
    $duplicateRefund = $request('refund', ['orderId' => $created['id']], $cashier);
    $check($duplicateRefund['_status'] === 409, 'an order cannot be refunded more than once');
    $paymentKinds = $db->query("SELECT GROUP_CONCAT(kind, ',') FROM payments WHERE order_id = " . (int)$created['id'])->fetchColumn();
    $check(str_contains($paymentKinds, 'sale') && str_contains($paymentKinds, 'refund'), 'sale and refund are retained as separate payment records');

    $shiftOrder = $request('order', [
        'table' => 4, 'items' => [['id' => (int)$menu, 'quantity' => 1]], 'idempotencyKey' => 'shift-cash-order',
    ], $waiter);
    $request('status', ['orderId' => $shiftOrder['id'], 'status' => 'preparing'], $kitchen);
    $request('status', ['orderId' => $shiftOrder['id'], 'status' => 'ready'], $kitchen);
    $request('status', ['orderId' => $shiftOrder['id'], 'status' => 'served'], $waiter);
    $shiftPayment = $request('payment', [
        'orderId' => $shiftOrder['id'], 'method' => 'cash', 'discountType' => 'none', 'tendered' => 400,
    ], $cashier);
    $check($shiftPayment['_status'] === 201, 'cashier can record a second cash sale for shift reconciliation');
    $cardOrder = $request('order', [
        'table' => 5, 'items' => [['id' => (int)$menu, 'quantity' => 1]], 'idempotencyKey' => 'noncash-payment-order',
    ], $waiter);
    $request('status', ['orderId' => $cardOrder['id'], 'status' => 'preparing'], $kitchen);
    $request('status', ['orderId' => $cardOrder['id'], 'status' => 'ready'], $kitchen);
    $request('status', ['orderId' => $cardOrder['id'], 'status' => 'served'], $waiter);
    $cardPayment = $request('payment', [
        'orderId' => $cardOrder['id'], 'method' => 'card', 'discountType' => 'none',
    ], $cashier);
    $check($cardPayment['_status'] === 201 && (float)$cardPayment['change'] === 0.0,
        'cashier can record non-cash payments without calculating cash change');

    $voidOrder = $request('order', [
        'table' => 1, 'items' => [['id' => (int)$menu, 'quantity' => 1]], 'idempotencyKey' => 'void-stock-test',
    ], $waiter);
    $cashierVoid = $request('void', ['orderId' => $voidOrder['id']], $cashier);
    $voidStatus = $db->query('SELECT status FROM orders WHERE id = ' . (int)$voidOrder['id'])->fetchColumn();
    $check($cashierVoid['_status'] === 200 && $voidStatus === 'cancelled', 'unpaid orders can be voided');
    $restoreMovement = (float)$db->query("SELECT SUM(quantity_change) FROM stock_movements WHERE reference = 'Void order #" . (int)$voidOrder['id'] . "'")->fetchColumn();
    $check(abs($restoreMovement - 0.04) < 0.0001, 'voiding an unpaid order restores its deducted stock');

    $newOrder = $request('order', [
        'table' => 1, 'items' => [['id' => (int)$menu, 'quantity' => 1]], 'idempotencyKey' => 'table-move-test-1',
    ], $waiter);
    $occupied = $request('order', [
        'table' => 3, 'items' => [['id' => (int)$menu, 'quantity' => 1]], 'idempotencyKey' => 'table-move-test-2',
    ], $waiter);
    $moveDenied = $request('move', ['from' => 1, 'to' => 3], $waiter);
    $check($moveDenied['_status'] === 409, 'active destination tables cannot be overwritten');
    $move = $request('move', ['from' => 1, 'to' => 2], $waiter);
    $movedTable = $db->query('SELECT table_id FROM orders WHERE id = ' . (int)$newOrder['id'])->fetchColumn();
    $check($move['_status'] === 200 && (int)$movedTable === 2, 'waiter can move an active order to an empty table');
    $closedCalls = $request('close-calls', [], $waiter);
    $remainingCalls = (int)$db->query("SELECT COUNT(*) FROM table_calls WHERE status = 'open'")->fetchColumn();
    $check($closedCalls['_status'] === 200 && $remainingCalls === 0, 'waiter can clear active table calls');

    $owner = $login('owner@example.test', 'Owner-Test-Pass-2026');
    $ownerBootstrap = $request('bootstrap', null, $owner);
    $check($ownerBootstrap['_status'] === 200 && count($ownerBootstrap['T']['staff']) === 4
        && count($ownerBootstrap['T']['deliveryRequests']) === 2 && count($ownerBootstrap['T']['cateringInquiries']) === 2
        && $ownerBootstrap['T']['cateringInquiries'][0][10] === [['California Maki', 30]],
        'owner bootstrap includes actionable delivery and multi-item catering requests');
    $check(in_array('&lt;script&gt;alert(1)&lt;/script&gt;', array_column($ownerBootstrap['T']['cateringInquiries'], 5), true),
        'customer catering text is escaped for the Owner UI');
    $check(count($ownerBootstrap['S']['fb']) === 1 && count($ownerBootstrap['T']['disc']) === 1
        && count($ownerBootstrap['T']['best']) > 0 && (float)$ownerBootstrap['T']['sales'] > 0,
        'owner reports include feedback, discounts, paid best sellers and sales totals');
    $newMenu = $request('menu-create', ['name' => 'QA Dish', 'category' => 'Maki', 'price' => 200], $owner);
    $duplicateMenu = $request('menu-create', ['name' => 'QA Dish', 'category' => 'Maki', 'price' => 200], $owner);
    $qaMenuId = (int)$newMenu['id'];
    $qaMenuInitial = $db->prepare('SELECT price,is_available FROM menu_items WHERE id = ?');
    $qaMenuInitial->execute([$qaMenuId]);
    $qaMenuInitial = $qaMenuInitial->fetch();
    $invalidCombinedMenuUpdate = $request('menu-update', ['id' => $qaMenuId, 'available' => false, 'price' => -1], $owner);
    $qaMenuAfterInvalidUpdate = $db->prepare('SELECT price,is_available FROM menu_items WHERE id = ?');
    $qaMenuAfterInvalidUpdate->execute([$qaMenuId]);
    $qaMenuAfterInvalidUpdate = $qaMenuAfterInvalidUpdate->fetch();
    $check($newMenu['_status'] === 201 && $duplicateMenu['_status'] === 409,
        'owner can create menu items and duplicate category names are rejected');
    $check($db->query('SELECT name FROM menu_items WHERE id = ' . $qaMenuId)->fetchColumn() === 'QA Dish',
        'menu-create returns the created menu item id');
    $check($invalidCombinedMenuUpdate['_status'] === 400
        && (float)$qaMenuAfterInvalidUpdate['price'] === (float)$qaMenuInitial['price']
        && (int)$qaMenuAfterInvalidUpdate['is_available'] === (int)$qaMenuInitial['is_available'],
        'invalid combined menu updates do not partially change availability or price');
    $validCombinedMenuUpdate = $request('menu-update', [
        'id' => $qaMenuId, 'name' => 'QA Dish Updated', 'category' => 'Ramen', 'price' => 225, 'available' => false,
    ], $owner);
    $qaMenuCategory = $db->prepare('SELECT c.name,m.price,m.is_available FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE m.id=?');
    $qaMenuCategory->execute([$qaMenuId]);
    $qaMenuAfterUpdate = $qaMenuCategory->fetch();
    $qaMenuCategory->closeCursor();
    $check($validCombinedMenuUpdate['_status'] === 200 && $qaMenuAfterUpdate['name'] === 'Ramen'
        && (float)$qaMenuAfterUpdate['price'] === 225.0 && (int)$qaMenuAfterUpdate['is_available'] === 0,
        'owner can update menu name, category, price and availability together');
    $existingMenu = $db->prepare('SELECT m.name,c.name AS category FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE m.id=?');
    $existingMenu->execute([(int)$menu]);
    $existingMenu = $existingMenu->fetch();
    $duplicateMenuUpdate = $request('menu-update', [
        'id' => $qaMenuId, 'name' => $existingMenu['name'], 'category' => $existingMenu['category'],
        'price' => 999, 'available' => true,
    ], $owner);
    $qaMenuAfterDuplicateStatement = $db->prepare('SELECT c.name,m.price,m.is_available FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE m.id=?');
    $qaMenuAfterDuplicateStatement->execute([$qaMenuId]);
    $qaMenuAfterDuplicate = $qaMenuAfterDuplicateStatement->fetch();
    $qaMenuAfterDuplicateStatement->closeCursor();
    $check($duplicateMenuUpdate['_status'] === 409 && $qaMenuAfterDuplicate['name'] === 'Ramen'
        && (float)$qaMenuAfterDuplicate['price'] === 225.0 && (int)$qaMenuAfterDuplicate['is_available'] === 0,
        'duplicate menu renames are rejected without partial updates');
    $minimum = $request('stock-minimum', ['id' => $salmonStockId, 'minimum' => 2], $owner);
    $recipe = $request('recipe-set', ['menuItemId' => $qaMenuId, 'stock' => 'Salmon', 'quantity' => 0.1], $owner);
    $recipeQuantity = (float)$db->query('SELECT quantity_per_item FROM menu_stock WHERE menu_item_id = ' . $qaMenuId)->fetchColumn();
    $check($minimum['_status'] === 200 && $recipe['_status'] === 200 && abs($recipeQuantity - 0.1) < 0.0001,
        'owner can configure low-stock thresholds and menu stock recipes');
    $newStaff = $request('staff-create', [
        'name' => 'Second Cashier', 'email' => 'cashier2@example.test',
        'password' => 'Cashier-Two-Test-2026', 'role' => 'cashier',
    ], $owner);
    $duplicateStaff = $request('staff-create', [
        'name' => 'Second Cashier', 'email' => 'cashier2@example.test',
        'password' => 'Cashier-Two-Test-2026', 'role' => 'cashier',
    ], $owner);
    $check($newStaff['_status'] === 201 && $duplicateStaff['_status'] === 409
        && (int)$db->query("SELECT id FROM staff WHERE email='cashier2@example.test'")->fetchColumn() === (int)$newStaff['id']
        && password_verify('Cashier-Two-Test-2026', $db->query("SELECT password_hash FROM staff WHERE email='cashier2@example.test'")->fetchColumn()),
        'owner can create staff with a hashed password and duplicate emails are rejected');
    $createdDelivery = $request('delivery-create', ['name' => 'QA Delivery', 'details' => 'Created for integration testing'], $owner);
    $invalidDeliveryTransition = $request('delivery-status', ['id' => $createdDelivery['id'], 'status' => 'delivered'], $owner);
    $deliveryReady = $request('delivery-status', ['id' => $createdDelivery['id'], 'status' => 'ready'], $owner);
    $deliveryDone = $request('delivery-status', ['id' => $createdDelivery['id'], 'status' => 'delivered'], $owner);
    $createdCatering = $request('catering-create', [
        'name' => 'Staff Catering Lead', 'phone' => '5557654321',
        'eventDate' => date('Y-m-d', strtotime('+45 days')), 'guestCount' => 55,
        'items' => [['id' => $customerMenuItem, 'quantity' => 50]],
        'requirements' => 'Company lunch', 'followUpNotes' => 'Call after 3 PM',
    ], $owner);
    $check($createdDelivery['_status'] === 201 && $invalidDeliveryTransition['_status'] === 409
        && $deliveryReady['_status'] === 200 && $deliveryDone['_status'] === 200 && $createdCatering['_status'] === 201
        && $db->query('SELECT name FROM deliveries WHERE id = ' . (int)$createdDelivery['id'])->fetchColumn() === 'QA Delivery'
        && $db->query('SELECT customer_name FROM catering_inquiries WHERE id = ' . (int)$createdCatering['id'])->fetchColumn() === 'Staff Catering Lead'
        && $db->query('SELECT source FROM catering_inquiries WHERE id = ' . (int)$createdCatering['id'])->fetchColumn() === 'staff',
        'owner can create a staff lead in the unified catering queue');
    $staffQueueBootstrap = $request('bootstrap', null, $owner);
    $staffCateringRows = array_values(array_filter(
        $staffQueueBootstrap['T']['cateringInquiries'],
        static fn(array $inquiry): bool => $inquiry[0] === $createdCatering['id']
    ));
    $check(count($staffCateringRows) === 1 && $staffCateringRows[0][8] === 'staff'
        && $staffCateringRows[0][9] === 'Call after 3 PM'
        && $staffCateringRows[0][10] === [['California Maki', 50]],
        'staff-entered inquiries share the Owner queue fields and menu selection');
    $invalidStaffCatering = $request('catering-create', [
        'name' => 'Invalid Staff Lead', 'phone' => '123', 'eventDate' => 'invalid',
        'guestCount' => 0, 'requirements' => 'Invalid',
    ], $owner);
    $longStaffNotes = $request('catering-create', [
        'name' => 'Long Notes Lead', 'phone' => '5557654321',
        'eventDate' => date('Y-m-d', strtotime('+45 days')), 'guestCount' => 12,
        'items' => [['id' => $customerMenuItem, 'quantity' => 1]],
        'requirements' => 'Valid inquiry', 'followUpNotes' => str_repeat('x', 3001),
    ], $owner);
    $check($invalidStaffCatering['_status'] === 400 && $longStaffNotes['_status'] === 400,
        'manual catering inquiries validate shared fields and follow-up note length');
    $invalidSetting = $request('setting', ['key' => 'database_password', 'value' => '1'], $owner);
    $disableQr = $request('setting', ['key' => 'qr', 'value' => '0'], $owner);
    $qrSettings = $request('bootstrap', null, $owner);
    $publicWithoutQr = $request('bootstrap', null, null, true);
    $restoreQr = $request('setting', ['key' => 'qr', 'value' => '1'], $owner);
    $check($invalidSetting['_status'] === 400 && $disableQr['_status'] === 200
        && (int)$qrSettings['S']['set']['qr'] === 0 && $publicWithoutQr['_status'] === 200
        && $restoreQr['_status'] === 200,
        'QR setting is persisted without disabling public menu bootstrap');
    $deliveryConfirmed = $request('delivery-request-status', ['id' => $deliveryRequest['id'], 'status' => 'confirmed'], $owner);
    $deliveryPreparing = $request('delivery-request-status', ['id' => $deliveryRequest['id'], 'status' => 'preparing'], $owner);
    $deliveryOutForDelivery = $request('delivery-request-status', ['id' => $deliveryRequest['id'], 'status' => 'out_for_delivery'], $owner);
    $deliveryDelivered = $request('delivery-request-status', ['id' => $deliveryRequest['id'], 'status' => 'delivered'], $owner);
    $invalidCustomerDeliveryTransition = $request('delivery-request-status', ['id' => $deliveryRequest['id'], 'status' => 'preparing'], $owner);
    $deliveryDeclined = $request('delivery-request-status', ['id' => $declinedDeliveryRequest['id'], 'status' => 'declined'], $owner);
    $cateringContacted = $request('catering-inquiry-update', [
        'id' => $cateringInquiry['id'], 'status' => 'contacted', 'followUpNotes' => 'Called, awaiting response',
    ], $owner);
    $cateringQuoted = $request('catering-inquiry-update', [
        'id' => $cateringInquiry['id'], 'status' => 'quoted', 'followUpNotes' => 'Quote discussed',
    ], $owner);
    $cateringConfirmed = $request('catering-inquiry-update', [
        'id' => $cateringInquiry['id'], 'status' => 'confirmed', 'followUpNotes' => 'Confirmed by staff for coordination',
    ], $owner);
    $invalidCateringStatus = $request('catering-inquiry-update', [
        'id' => $cateringInquiry['id'], 'status' => 'paid', 'followUpNotes' => 'Invalid',
    ], $owner);
    $tooLongCateringNotes = $request('catering-inquiry-update', [
        'id' => $cateringInquiry['id'], 'status' => 'confirmed', 'followUpNotes' => str_repeat('x', 3001),
    ], $owner);
    $invalidCateringNotes = $request('catering-inquiry-update', [
        'id' => $cateringInquiry['id'], 'status' => 'confirmed', 'followUpNotes' => ['not', 'text'],
    ], $owner);
    $cateringSaved = $db->prepare('SELECT status,follow_up_notes FROM catering_inquiries WHERE id = ?');
    $cateringSaved->execute([$cateringInquiry['id']]);
    $cateringSaved = $cateringSaved->fetch();
    $cateringSavedStatus = $cateringSaved['status'];
    $cateringSavedNotes = $cateringSaved['follow_up_notes'];
    $cateringSaved = null;
    $db->prepare("UPDATE catering_inquiries SET status = 'completed' WHERE id = ?")->execute([$createdCatering['id']]);
    $legacyCompletedCatering = $request('catering-inquiry-update', [
        'id' => $createdCatering['id'], 'status' => 'completed', 'followUpNotes' => 'Legacy completed can be updated with notes',
    ], $owner);
    $cateringCompletedNotes = $request('catering-inquiry-update', [
        'id' => $createdCatering['id'], 'followUpNotes' => '',
    ], $owner);
    $check($deliveryConfirmed['_status'] === 200 && $deliveryPreparing['_status'] === 200
        && $deliveryOutForDelivery['_status'] === 200 && $deliveryDelivered['_status'] === 200
        && $declinedDeliveryRequest['_status'] === 201 && $deliveryDeclined['_status'] === 200
        && $cateringContacted['_status'] === 200 && $cateringQuoted['_status'] === 200
        && $cateringConfirmed['_status'] === 200 && $cateringSavedStatus === 'confirmed'
        && $cateringSavedNotes === 'Confirmed by staff for coordination'
        && $invalidCateringStatus['_status'] === 400 && $tooLongCateringNotes['_status'] === 400
        && $invalidCateringNotes['_status'] === 400
        && $legacyCompletedCatering['_status'] === 200 && $cateringCompletedNotes['_status'] === 200
        && $invalidCustomerDeliveryTransition['_status'] === 409
        && $db->query('SELECT status FROM customer_delivery_requests WHERE id = ' . (int)$deliveryRequest['id'])->fetchColumn() === 'delivered'
        && $db->query('SELECT status FROM customer_delivery_requests WHERE id = ' . (int)$declinedDeliveryRequest['id'])->fetchColumn() === 'declined',
        'owner can dispatch, deliver, or decline requests and edit catering follow-up fields');
    $ownerRequestMessage = $request('customer-request-message', [
        'type' => 'delivery', 'id' => $deliveryRequest['id'], 'message' => 'What time would you like delivery?',
    ], $owner);
    $deliveryCustomerReply = $request('customer-request-reply', [
        'type' => 'delivery', 'requestKey' => $deliveryPayload['requestKey'], 'message' => 'Please deliver around 6 PM.',
    ], null, true);
    $customerRequestConversation = $request('customer-request-data', [
        'deliveryKeys' => [$deliveryPayload['requestKey']], 'cateringKeys' => [$cateringPayload['requestKey']],
    ], null, true);
    $check($ownerRequestMessage['_status'] === 201 && $deliveryCustomerReply['_status'] === 201
        && count($customerRequestConversation['delivery'][0]['messages']) === 2
        && $customerRequestConversation['delivery'][0]['messages'][0][0] === 'owner'
        && $customerRequestConversation['delivery'][0]['messages'][1][0] === 'customer'
        && count($customerRequestConversation['catering'][0]['messages']) === 1,
        'owner and customer can exchange messages on their delivery and catering requests');
    $ownerConversationBootstrap = $request('bootstrap', null, $owner);
    $ownerDeliveryRows = array_values(array_filter(
        $ownerConversationBootstrap['T']['deliveryRequests'],
        static fn(array $request): bool => $request[0] === $deliveryRequest['id']
    ));
    $ownerCateringRows = array_values(array_filter(
        $ownerConversationBootstrap['T']['cateringInquiries'],
        static fn(array $inquiry): bool => $inquiry[0] === $cateringInquiry['id']
    ));
    $check(count($ownerDeliveryRows) === 1 && count($ownerDeliveryRows[0][7]) === 2
        && count($ownerCateringRows) === 1 && count($ownerCateringRows[0][11]) === 1,
        'owner request screens receive the customer conversation history');
    $stockBeforeRestock = (float)$db->query("SELECT quantity FROM stock_items WHERE name = 'Salmon'")->fetchColumn();
    $restock = $request('stock-add', ['stock' => 'Salmon', 'amount' => 1], $owner);
    $stockAfterRestock = (float)$db->query("SELECT quantity FROM stock_items WHERE name = 'Salmon'")->fetchColumn();
    $check($restock['_status'] === 200 && abs($stockAfterRestock - $stockBeforeRestock - 1) < 0.0001, 'owner stock additions persist as inventory movements');
    $cashierTwo = $login('cashier2@example.test', 'Cashier-Two-Test-2026');
    $cashierTwoBootstrap = $request('bootstrap', null, $cashierTwo);
    $cashierOneBootstrap = $request('bootstrap', null, $cashier);
    $check((float)$cashierOneBootstrap['T']['shiftCash'] === 335.0
        && (float)$cashierTwoBootstrap['T']['shiftCash'] === 0.0,
        'cashier shift totals include only that cashier’s cash transactions');
    $cashierTwoClose = $request('shift-close', ['openingFloat' => 1000, 'countedCash' => 1000], $cashierTwo);
    $cashierOneClose = $request('shift-close', ['openingFloat' => 1000, 'countedCash' => 1335], $cashier);
    $check($cashierTwoClose['_status'] === 201 && (float)$cashierTwoClose['expectedCash'] === 1000.0
        && $cashierOneClose['_status'] === 201 && (float)$cashierOneClose['expectedCash'] === 1335.0,
        'cashier shift close reconciles opening float, their own cash sales and refunds');
    $logout = $request('logout', [], $cashierTwo);
    $loggedOutSession = $request('session');
    $check($logout['_status'] === 200 && $loggedOutSession['staff'] === null,
        'logout destroys the staff session and clears API authentication');

    echo "All {$assertions} API assertions passed." . PHP_EOL;
} finally {
    proc_terminate($server);
    proc_close($server);
    @unlink($databaseFile);
    @unlink($databaseFile . '-journal');
    @unlink($databaseFile . '-wal');
    @unlink($databaseFile . '-shm');
    @unlink($errorLog);
    @unlink($environmentFile);
}
