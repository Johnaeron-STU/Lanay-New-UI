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
$environment = getenv();
$environment['LANAY_DSN'] = $dsn;
$environment['LANAY_DB_USER'] = '';
$environment['LANAY_DB_PASSWORD'] = '';
$environment['LANAY_ENVIRONMENT'] = 'testing';
$environment['LANAY_SESSION_SECURE'] = '0';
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
        $details = @file_get_contents($errorLog) ?: '';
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
    $invalidDeliveryPhone = $request('customer-delivery', [
        'name' => 'Customer', 'phone' => 'not a phone', 'address' => '123 Sample Street',
        'items' => [['id' => $customerMenuItem, 'quantity' => 1]], 'requestKey' => 'delivery-invalid-phone',
    ], null, true);
    $check($invalidDeliveryPhone['_status'] === 400, 'public delivery requests validate phone numbers');
    $invalidDeliveryItems = $request('customer-delivery', [
        'name' => 'Customer', 'phone' => '+1 555 123 4567', 'address' => '123 Sample Street',
        'items' => [], 'requestKey' => 'delivery-empty-items',
    ], null, true);
    $check($invalidDeliveryItems['_status'] === 400, 'public delivery requests require menu items');
    $deliveryPayload = [
        'name' => 'Customer One', 'phone' => '+1 (555) 123-4567', 'address' => '123 Sample Street, Unit 4',
        'items' => [['id' => $customerMenuItem, 'quantity' => 2]], 'requestKey' => 'delivery-valid-request',
    ];
    $deliveryRequest = $request('customer-delivery', $deliveryPayload, null, true);
    $duplicateDelivery = $request('customer-delivery', $deliveryPayload, null, true);
    $check($deliveryRequest['_status'] === 201 && $duplicateDelivery['duplicate'] === true && $duplicateDelivery['id'] === $deliveryRequest['id'], 'public delivery requests persist with duplicate-submit protection');
    $customerDeliveryData = $request('customer-request-data', [
        'deliveryKeys' => [$deliveryPayload['requestKey']], 'cateringKeys' => [],
    ], null, true);
    $check($customerDeliveryData['_status'] === 200 && count($customerDeliveryData['delivery']) === 1
        && $customerDeliveryData['delivery'][0]['requestKey'] === $deliveryPayload['requestKey'],
        'customers can retrieve only requests addressed by their private request key');
    $unauthorizedDeliveryManagement = $request('delivery-request-status', ['id' => $deliveryRequest['id'], 'status' => 'confirmed'], null, true);
    $unauthorizedCateringManagement = $request('catering-inquiry-status', ['id' => 1, 'status' => 'contacted'], null, true);
    $check($unauthorizedDeliveryManagement['_status'] === 401 && $unauthorizedCateringManagement['_status'] === 401, 'public forms cannot access owner request-management actions');
    $invalidCateringDate = $request('catering-inquiry', [
        'name' => 'Customer', 'phone' => '5551234567', 'eventDate' => 'not-a-date',
        'guestCount' => 25, 'requirements' => 'Family event', 'requestKey' => 'catering-invalid-date',
    ], null, true);
    $check($invalidCateringDate['_status'] === 400, 'catering inquiries validate event dates');
    $cateringPayload = [
        'name' => 'Catering Customer', 'phone' => '5551234567', 'eventDate' => date('Y-m-d', strtotime('+30 days')),
        'guestCount' => 40, 'requirements' => 'Family event, please call in the afternoon.',
        'requestKey' => 'catering-valid-inquiry',
    ];
    $cateringInquiry = $request('catering-inquiry', $cateringPayload, null, true);
    $duplicateCatering = $request('catering-inquiry', $cateringPayload, null, true);
    $check($cateringInquiry['_status'] === 201 && $duplicateCatering['duplicate'] === true, 'public catering inquiries persist with duplicate-submit protection');
    $cateringCustomerReply = $request('customer-request-reply', [
        'type' => 'catering', 'requestKey' => $cateringPayload['requestKey'], 'message' => 'Can you share menu options?',
    ], null, true);
    $check($cateringCustomerReply['_status'] === 201, 'customers can reply within their catering inquiry');
    $publicStaffAction = $request('staff-create', [
        'name' => 'Injected Owner', 'email' => 'unexpected@example.test',
        'password' => 'NotARealPassword-123', 'role' => 'owner',
    ], null, true);
    $check($publicStaffAction['_status'] === 401, 'public routes cannot create staff accounts');
    $waiter = $login('waiter@example.test', 'Waiter-Test-Pass-2026');
    $check($waiter['staff']['role'] === 'waiter', 'authenticated session carries the server-side role');
    $waiterBootstrap = $request('bootstrap', null, $waiter);
    $check($waiterBootstrap['_status'] === 200 && $waiterBootstrap['T']['staff'] === [] && (float)$waiterBootstrap['T']['sales'] === 0.0, 'staff bootstrap limits owner and sales data by role');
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
    $preparing = $request('status', ['orderId' => $created['id'], 'status' => 'preparing'], $kitchen);
    $ready = $request('status', ['orderId' => $created['id'], 'status' => 'ready'], $kitchen);
    $check($preparing['_status'] === 200 && $ready['_status'] === 200, 'kitchen can advance an order through valid states');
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
    $check($payment['_status'] === 201 && (float)$payment['discount'] === 67.0 && (float)$payment['due'] === 268.0 && (float)$payment['change'] === 232.0, 'cashier payment applies the 20% discount and calculates change: ' . json_encode($payment));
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

    $owner = $login('owner@example.test', 'Owner-Test-Pass-2026');
    $ownerBootstrap = $request('bootstrap', null, $owner);
    $check($ownerBootstrap['_status'] === 200 && count($ownerBootstrap['T']['staff']) === 4
        && count($ownerBootstrap['T']['deliveryRequests']) === 1 && count($ownerBootstrap['T']['cateringInquiries']) === 1,
        'owner bootstrap includes management and customer-submitted requests');
    $deliveryConfirmed = $request('delivery-request-status', ['id' => $deliveryRequest['id'], 'status' => 'confirmed'], $owner);
    $cateringContacted = $request('catering-inquiry-status', ['id' => $cateringInquiry['id'], 'status' => 'contacted'], $owner);
    $invalidDeliveryTransition = $request('delivery-request-status', ['id' => $deliveryRequest['id'], 'status' => 'completed'], $owner);
    $check($deliveryConfirmed['_status'] === 200 && $cateringContacted['_status'] === 200 && $invalidDeliveryTransition['_status'] === 409,
        'owner can update requests only through valid management transitions');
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
    $check(count($ownerConversationBootstrap['T']['deliveryRequests'][0][7]) === 2
        && count($ownerConversationBootstrap['T']['cateringInquiries'][0][8]) === 1,
        'owner request screens receive the customer conversation history');
    $stockBeforeRestock = (float)$db->query("SELECT quantity FROM stock_items WHERE name = 'Salmon'")->fetchColumn();
    $restock = $request('stock-add', ['stock' => 'Salmon', 'amount' => 1], $owner);
    $stockAfterRestock = (float)$db->query("SELECT quantity FROM stock_items WHERE name = 'Salmon'")->fetchColumn();
    $check($restock['_status'] === 200 && abs($stockAfterRestock - $stockBeforeRestock - 1) < 0.0001, 'owner stock additions persist as inventory movements');

    echo "All {$assertions} API assertions passed." . PHP_EOL;
} finally {
    proc_terminate($server);
    proc_close($server);
    @unlink($databaseFile);
    @unlink($databaseFile . '-journal');
    @unlink($databaseFile . '-wal');
    @unlink($databaseFile . '-shm');
    @unlink($errorLog);
}
