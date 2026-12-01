<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $message, int $status = 400): never
{
    respond(['error' => $message], $status);
}

function input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        fail('Request body must be a JSON object.');
    }
    return $body;
}

function staff_user(): ?array
{
    return isset($_SESSION['staff']) && is_array($_SESSION['staff']) ? $_SESSION['staff'] : null;
}

function require_role(string ...$roles): array
{
    $staff = staff_user();
    if (!$staff) {
        fail('Sign in is required.', 401);
    }
    if (!in_array($staff['role'], $roles, true)) {
        fail('Your account is not authorized for this action.', 403);
    }
    return $staff;
}

function require_csrf(): void
{
    $expected = $_SESSION['csrf'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($expected) || $expected === '' || !hash_equals($expected, $provided)) {
        fail('Session verification failed. Reload the page and try again.', 403);
    }
}

function valid_text(mixed $value, string $label, int $max = 160): string
{
    if (!is_string($value)) {
        fail($label . ' is required.');
    }
    $value = trim($value);
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($value === '' || $length > $max) {
        fail($label . ' must be between 1 and ' . $max . ' characters.');
    }
    return $value;
}

function money(mixed $value, string $label, float $minimum = 0): float
{
    if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < $minimum) {
        fail($label . ' must be a valid amount.');
    }
    return round((float)$value, 2);
}

function valid_phone(mixed $value): string
{
    $phone = valid_text($value, 'Phone number', 30);
    $digits = preg_replace('/\D+/', '', $phone);
    if (!preg_match('/^[0-9+(). -]+$/', $phone) || strlen((string)$digits) < 7 || strlen((string)$digits) > 15) {
        fail('Enter a valid phone number.');
    }
    return $phone;
}

function request_messages(PDO $db, string $requestColumn, array $requestIds): array
{
    if (!in_array($requestColumn, ['delivery_request_id', 'catering_inquiry_id'], true) || !$requestIds) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
    $stmt = $db->prepare(
        'SELECT ' . $requestColumn . ' AS request_id, sender, message, created_at
         FROM customer_request_messages WHERE ' . $requestColumn . ' IN (' . $placeholders . ') ORDER BY id'
    );
    $stmt->execute($requestIds);
    $messages = [];
    foreach ($stmt->fetchAll() as $row) {
        $id = (int)$row['request_id'];
        $messages[$id][] = [$row['sender'], $row['message'], $row['created_at']];
    }
    return $messages;
}

function catering_items_by_inquiry(PDO $db, array $inquiryIds): array
{
    if (!$inquiryIds) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($inquiryIds), '?'));
    $stmt = $db->prepare(
        'SELECT catering_inquiry_id, item_name, quantity
         FROM catering_inquiry_items WHERE catering_inquiry_id IN (' . $placeholders . ')
         ORDER BY catering_inquiry_id, id'
    );
    $stmt->execute($inquiryIds);
    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        $items[(int)$row['catering_inquiry_id']][] = [$row['item_name'], (int)$row['quantity']];
    }
    return $items;
}

function customer_request_records(PDO $db, string $type, mixed $keys): array
{
    if (!in_array($type, ['delivery', 'catering'], true) || !is_array($keys) || count($keys) > 50) {
        fail('Customer request lookup is invalid.');
    }
    foreach ($keys as $key) {
        if (!is_string($key) || $key === '' || strlen($key) > 100) {
            fail('Customer request lookup keys are invalid.');
        }
    }
    $keys = array_values(array_unique($keys));
    if (!$keys) {
        return [];
    }
    $table = $type === 'delivery' ? 'customer_delivery_requests' : 'catering_inquiries';
    $column = $type === 'delivery' ? 'delivery_request_id' : 'catering_inquiry_id';
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $stmt = $db->prepare('SELECT * FROM ' . $table . ' WHERE request_key IN (' . $placeholders . ') ORDER BY id DESC');
    $stmt->execute($keys);
    $rows = $stmt->fetchAll();
    $messages = request_messages($db, $column, array_map(static fn(array $row): int => (int)$row['id'], $rows));
    $cateringItems = $type === 'catering'
        ? catering_items_by_inquiry($db, array_map(static fn(array $row): int => (int)$row['id'], $rows))
        : [];
    return array_map(static function (array $row) use ($type, $messages, $cateringItems): array {
        $id = (int)$row['id'];
        $request = [
            'id' => $id,
            'requestKey' => $row['request_key'],
            'name' => $row['customer_name'],
            'phone' => $row['phone'],
            'status' => $row['status'],
            'createdAt' => $row['created_at'],
            'messages' => $messages[$id] ?? [],
        ];
        if ($type === 'delivery') {
            $request['address'] = $row['address'];
            $request['items'] = json_decode($row['items_json'], true) ?: [];
        } else {
            $request['eventDate'] = $row['event_date'];
            $request['guestCount'] = (int)$row['guest_count'];
            $request['requirements'] = $row['requirements'];
            $request['items'] = array_map(static fn(array $item): array => [
                'name' => $item[0], 'quantity' => $item[1],
            ], $cateringItems[$id] ?? []);
        }
        return $request;
    }, $rows);
}

function valid_catering_fields(array $data): array
{
    $name = valid_text($data['name'] ?? null, 'Contact name', 120);
    $phone = valid_phone($data['phone'] ?? null);
    $eventDate = $data['eventDate'] ?? null;
    $guests = filter_var($data['guestCount'] ?? null, FILTER_VALIDATE_INT);
    $requirements = valid_text($data['requirements'] ?? null, 'Event requirements', 3000);
    $date = is_string($eventDate) ? DateTimeImmutable::createFromFormat('!Y-m-d', $eventDate) : false;
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (!$date || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))
        || $date->format('Y-m-d') !== $eventDate || $eventDate < date('Y-m-d')) {
        fail('Choose a valid event date today or later.');
    }
    if (!$guests || $guests < 1 || $guests > 10000) {
        fail('Guest count must be between 1 and 10000.');
    }

    return [$name, $phone, $eventDate, $guests, $requirements];
}

function valid_catering_items(PDO $db, mixed $items): array
{
    if (!is_array($items) || count($items) < 1 || count($items) > 50) {
        fail('A catering inquiry needs between 1 and 50 menu items.');
    }

    $normalized = [];
    $seen = [];
    $query = $db->prepare('SELECT id, name, is_available FROM menu_items WHERE id = ?');
    foreach ($items as $item) {
        if (!is_array($item) || !isset($item['id'], $item['quantity'])) {
            fail('Each catering item needs a menu item id and quantity.');
        }
        $itemId = filter_var($item['id'], FILTER_VALIDATE_INT);
        $quantity = filter_var($item['quantity'], FILTER_VALIDATE_INT);
        if (!$itemId || !$quantity || $quantity < 1 || $quantity > 10000 || isset($seen[$itemId])) {
            fail('Catering item ids must be unique and quantities must be between 1 and 10000.');
        }
        $query->execute([$itemId]);
        $menuItem = $query->fetch();
        if (!$menuItem || !(int)$menuItem['is_available']) {
            fail('A selected catering item is sold out or no longer available.', 409);
        }
        $seen[$itemId] = true;
        $normalized[] = [
            'id' => (int)$itemId,
            'name' => $menuItem['name'],
            'quantity' => (int)$quantity,
        ];
    }

    return $normalized;
}

function save_catering_items(PDO $db, int $inquiryId, array $items): void
{
    $insert = $db->prepare(
        'INSERT INTO catering_inquiry_items (catering_inquiry_id,menu_item_id,item_name,quantity) VALUES (?,?,?,?)'
    );
    foreach ($items as $item) {
        $insert->execute([$inquiryId, $item['id'], $item['name'], $item['quantity']]);
    }
}

function html_safe_data(mixed $value): mixed
{
    if (is_string($value)) {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    if (is_array($value)) {
        foreach ($value as $key => $child) {
            $value[$key] = html_safe_data($child);
        }
    }
    return $value;
}

function record_activity(PDO $db, ?int $staffId, string $message): void
{
    $stmt = $db->prepare('INSERT INTO activity_log (staff_id, action) VALUES (?, ?)');
    $stmt->execute([$staffId, $message]);
}

function table_exists(PDO $db, int $tableId): bool
{
    $stmt = $db->prepare('SELECT 1 FROM dining_tables WHERE id = ? AND is_active = 1');
    $stmt->execute([$tableId]);
    return (bool)$stmt->fetchColumn();
}

function get_bootstrap(PDO $db, ?array $staff, int $tableId): array
{
    $menu = $db->query(
        'SELECT m.id, c.name AS category, m.name, m.description, m.price, m.icon, m.is_featured, m.is_available
         FROM menu_items m JOIN categories c ON c.id = m.category_id ORDER BY c.sort_order, m.id'
    )->fetchAll();
    foreach ($menu as &$item) {
        $item = [
            'id' => (int)$item['id'], 'c' => $item['category'], 'n' => $item['name'],
            'd' => $item['description'] ?? '', 'p' => (float)$item['price'], 'e' => $item['icon'],
            't' => (int)$item['is_featured'], 'on' => (int)$item['is_available'],
        ];
    }
    unset($item);

    $cats = $db->query('SELECT name FROM categories ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN);
    $tables = $db->query('SELECT id, seats FROM dining_tables WHERE is_active = 1 ORDER BY id')->fetchAll();
    $settings = [];
    foreach ($db->query('SELECT setting_key, setting_value FROM settings') as $row) {
        $settings[$row['setting_key']] = (int)$row['setting_value'];
    }

    $orderSql = 'SELECT o.id, o.table_id, o.status, o.created_at, o.subtotal, oi.menu_item_id, oi.item_name, oi.unit_price, oi.quantity, oi.note
                 FROM orders o JOIN order_items oi ON oi.order_id = o.id';
    $params = [];
    if (!$staff) {
        $orderSql .= ' WHERE o.table_id = ? AND o.status NOT IN (\'paid\', \'cancelled\', \'refunded\')';
        $params[] = $tableId;
    }
    $orderSql .= ' ORDER BY o.id DESC, oi.id';
    $stmt = $db->prepare($orderSql);
    $stmt->execute($params);
    $orders = [];
    foreach ($stmt->fetchAll() as $row) {
        $id = (int)$row['id'];
        if (!isset($orders[$id])) {
            $orders[$id] = [
                'id' => $id, 'tb' => (int)$row['table_id'], 'st' => $row['status'],
                't' => strtotime($row['created_at']) * 1000, 'subtotal' => (float)$row['subtotal'], 'it' => [],
            ];
        }
        $orders[$id]['it'][] = [
            $row['menu_item_id'] === null ? 0 : (int)$row['menu_item_id'],
            (int)$row['quantity'], $row['note'] ?? '',
            ['n' => $row['item_name'], 'p' => (float)$row['unit_price']],
        ];
    }
    $orders = array_values($orders);

    $openBills = $db->query("SELECT table_id FROM bill_requests WHERE status = 'open'")->fetchAll(PDO::FETCH_COLUMN);
    $openCalls = $db->query("SELECT table_id, message FROM table_calls WHERE status = 'open' ORDER BY id")->fetchAll();

    if (!$staff) {
        return [
            'MENU' => $menu, 'CATS' => $cats, 'TB' => array_map('intval', array_column($tables, 'id')),
            'SEATS' => array_map('intval', array_column($tables, 'seats')), 'S' => [
                'orders' => $orders, 'bill' => array_map('intval', $openBills), 'calls' => array_map(
                    static fn(array $call): array => ['tb' => (int)$call['table_id'], 'w' => $call['message']],
                    $openCalls
                ), 'set' => $settings, 'fb' => [],
            ],
        ];
    }

    $stocks = $db->query('SELECT id, name, unit, quantity, minimum_quantity FROM stock_items ORDER BY id')->fetchAll();
    $isOwner = $staff['role'] === 'owner';
    $isKitchen = $staff['role'] === 'kitchen';
    $isCashier = $staff['role'] === 'cashier';
    $staffRows = $isOwner
        ? $db->query('SELECT name, role FROM staff WHERE is_active = 1 ORDER BY id')->fetchAll()
        : [];
    $deliveries = $db->query('SELECT id, name, details, status FROM deliveries ORDER BY id DESC')->fetchAll();
    $customerDeliveries = $isOwner ? $db->query(
        'SELECT id, customer_name, phone, address, items_json, status, created_at
         FROM customer_delivery_requests ORDER BY id DESC LIMIT 200'
    )->fetchAll() : [];
    $cateringInquiries = $isOwner ? $db->query(
        'SELECT id, customer_name, phone, event_date, guest_count, requirements, status, created_at, source, follow_up_notes
         FROM catering_inquiries ORDER BY id DESC LIMIT 200'
    )->fetchAll() : [];
    $deliveryMessages = $isOwner
        ? request_messages($db, 'delivery_request_id', array_map(static fn(array $row): int => (int)$row['id'], $customerDeliveries))
        : [];
    $cateringMessages = $isOwner
        ? request_messages($db, 'catering_inquiry_id', array_map(static fn(array $row): int => (int)$row['id'], $cateringInquiries))
        : [];
    $cateringInquiryItems = $isOwner ? $db->query(
        'SELECT catering_inquiry_id, item_name, quantity
         FROM catering_inquiry_items ORDER BY catering_inquiry_id DESC, id'
    )->fetchAll() : [];
    $cateringItemsByInquiry = [];
    foreach ($cateringInquiryItems as $item) {
        $cateringItemsByInquiry[(int)$item['catering_inquiry_id']][] = [
            $item['item_name'], (int)$item['quantity'],
        ];
    }
    $feedback = $db->query('SELECT customer_name, rating, comment FROM feedback ORDER BY id DESC')->fetchAll();
    $activity = $db->query(
        'SELECT COALESCE(s.name, \'System\') AS staff_name, a.action, a.created_at
         FROM activity_log a LEFT JOIN staff s ON s.id = a.staff_id ORDER BY a.id DESC LIMIT 100'
    )->fetchAll();
    $discountRows = $isOwner ? $db->query(
        'SELECT d.created_at, d.order_id, d.type, d.customer_name, d.id_number FROM discounts d ORDER BY d.id DESC LIMIT 100'
    )->fetchAll() : [];
    $totals = $db->query(
        "SELECT
          COALESCE(SUM(CASE WHEN kind = 'sale' THEN amount WHEN kind IN ('refund','void') THEN -amount ELSE 0 END), 0) sales,
          COALESCE(SUM(CASE WHEN method = 'cash' AND kind = 'sale' THEN amount WHEN method = 'cash' AND kind = 'refund' THEN -amount ELSE 0 END), 0) cash
         FROM payments"
    )->fetch();
    $shiftCash = 0.0;
    if ($isCashier) {
        $lastShift = $db->prepare('SELECT MAX(closed_at) FROM shifts WHERE staff_id = ?');
        $lastShift->execute([$staff['id']]);
        $shiftStart = $lastShift->fetchColumn();
        $shiftPayments = $db->prepare(
            "SELECT COALESCE(SUM(CASE WHEN kind = 'sale' THEN amount WHEN kind = 'refund' THEN -amount ELSE 0 END),0)
             FROM payments WHERE method = 'cash' AND staff_id = ?
               AND created_at > COALESCE(?, '1970-01-01 00:00:00')"
        );
        $shiftPayments->execute([$staff['id'], $shiftStart]);
        $shiftCash = (float)$shiftPayments->fetchColumn();
    }
    $weekly = [];
    $bestSellers = [];
    if ($isOwner) {
        $weeklySql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "SELECT DATE(created_at) AS sale_date, SUM(CASE WHEN kind = 'sale' THEN amount WHEN kind = 'refund' THEN -amount ELSE 0 END) AS amount FROM payments WHERE DATE(created_at) >= DATE('now','-6 day') GROUP BY DATE(created_at) ORDER BY sale_date"
            : "SELECT DATE(created_at) AS sale_date, SUM(CASE WHEN kind = 'sale' THEN amount WHEN kind = 'refund' THEN -amount ELSE 0 END) AS amount FROM payments WHERE created_at >= CURRENT_DATE - INTERVAL 6 DAY GROUP BY DATE(created_at) ORDER BY sale_date";
        $weekly = $db->query($weeklySql)->fetchAll();
        $bestSellers = $db->query(
        "SELECT oi.menu_item_id, SUM(oi.quantity) AS quantity
         FROM order_items oi JOIN orders o ON o.id = oi.order_id
         WHERE o.status = 'paid' AND oi.menu_item_id IS NOT NULL
         GROUP BY oi.menu_item_id ORDER BY quantity DESC LIMIT 5"
        )->fetchAll();
    }
    $waste = ($isOwner || $isKitchen) ? $db->query(
        "SELECT sm.created_at, si.name, ABS(sm.quantity_change) AS amount, sm.reference
         FROM stock_movements sm JOIN stock_items si ON si.id = sm.stock_item_id
         WHERE sm.reason = 'waste' ORDER BY sm.id DESC LIMIT 100"
    )->fetchAll() : [];

    return [
        'MENU' => $menu, 'CATS' => $cats, 'TB' => array_map('intval', array_column($tables, 'id')),
        'SEATS' => array_map('intval', array_column($tables, 'seats')),
        'S' => [
            'orders' => $orders, 'bill' => array_map('intval', $openBills),
            'calls' => array_map(static fn(array $call): array => ['tb' => (int)$call['table_id'], 'w' => $call['message']], $openCalls),
            'set' => $settings, 'fb' => $isOwner ? array_map(static fn(array $row): array => [$row['customer_name'], (int)$row['rating'], $row['comment']], $feedback) : [],
        ],
        'T' => [
            'sales' => ($isOwner || $isCashier) ? (float)$totals['sales'] : 0,
            'cash' => ($isOwner || $isCashier) ? (float)$totals['cash'] : 0,
            'shiftCash' => $shiftCash,
            'stock' => ($isOwner || $isKitchen) ? array_map(static fn(array $s): array => [$s['name'], $s['unit'], (float)$s['quantity'], (float)$s['minimum_quantity'], (int)$s['id']], $stocks) : [],
            'staff' => array_map(static fn(array $s): array => [$s['name'], ucfirst($s['role'])], $staffRows),
            'deliv' => $isOwner ? array_map(static fn(array $d): array => [$d['name'], $d['details'], ucfirst($d['status']), (int)$d['id']], $deliveries) : [],
            'deliveryRequests' => array_map(static fn(array $d): array => [
                (int)$d['id'], $d['customer_name'], $d['phone'], $d['address'],
                json_decode($d['items_json'], true) ?: [], $d['status'], $d['created_at'],
                $deliveryMessages[(int)$d['id']] ?? [],
            ], $customerDeliveries),
            'cateringInquiries' => array_map(fn(array $c): array => [
                (int)$c['id'], $c['customer_name'], $c['phone'], $c['event_date'],
                (int)$c['guest_count'], $c['requirements'], $c['status'], $c['created_at'],
                $c['source'], $c['follow_up_notes'] ?? '',
                $cateringItemsByInquiry[(int)$c['id']] ?? [],
                $cateringMessages[(int)$c['id']] ?? [],
            ], $cateringInquiries),
            'waste' => array_map(static fn(array $w): array => [date('H:i', strtotime($w['created_at'])), $w['name'], $w['amount'], $w['reference']], $waste),
            'weekly' => $isOwner ? array_map(static fn(array $day): array => [$day['sale_date'], (float)$day['amount']], $weekly) : [],
            'best' => $isOwner ? array_map(static fn(array $row): array => [(int)$row['menu_item_id'], (int)$row['quantity']], $bestSellers) : [],
            'log' => $isOwner ? array_map(static fn(array $a): array => [date('H:i', strtotime($a['created_at'])), $a['staff_name'], $a['action']], $activity) : [],
            'disc' => array_map(static fn(array $d): array => [date('H:i', strtotime($d['created_at'])), '#' . $d['order_id'], strtoupper($d['type']), $d['customer_name'], $d['id_number']], $discountRows),
        ],
        'staff' => ['id' => (int)$staff['id'], 'name' => $staff['name'], 'role' => $staff['role']],
    ];
}

function insert_order(PDO $db, array $data, ?array $staff): array
{
    $table = filter_var($data['table'] ?? null, FILTER_VALIDATE_INT);
    if (!$table || !table_exists($db, (int)$table)) {
        fail('Choose an active table.');
    }
    $key = valid_text($data['idempotencyKey'] ?? null, 'Order request key', 100);
    $items = $data['items'] ?? null;
    if (!is_array($items) || count($items) < 1 || count($items) > 50) {
        fail('An order must contain between 1 and 50 distinct items.');
    }

    $db->beginTransaction();
    try {
        $existing = $db->prepare('SELECT id FROM orders WHERE idempotency_key = ?');
        $existing->execute([$key]);
        $existingId = $existing->fetchColumn();
        if ($existingId) {
            $db->commit();
            return ['id' => (int)$existingId, 'duplicate' => true];
        }

        $normalized = [];
        $subtotal = 0.0;
        $itemSql = 'SELECT id, name, price, is_available FROM menu_items WHERE id = ?';
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $itemSql .= ' FOR UPDATE';
        }
        $itemQuery = $db->prepare($itemSql);
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['id'], $item['quantity'])) {
                fail('Each order item needs an item id and quantity.');
            }
            $id = filter_var($item['id'], FILTER_VALIDATE_INT);
            $quantity = filter_var($item['quantity'], FILTER_VALIDATE_INT);
            if (!$id || !$quantity || $quantity < 1 || $quantity > 50) {
                fail('Order item ids and quantities are invalid.');
            }
            $itemQuery->execute([$id]);
            $menuItem = $itemQuery->fetch();
            if (!$menuItem || !(int)$menuItem['is_available']) {
                fail('A selected item is sold out or no longer available.', 409);
            }
            $note = trim((string)($item['note'] ?? ''));
            if (mb_strlen($note) > 500) {
                fail('Item notes may not exceed 500 characters.');
            }
            $normalized[] = [
                'id' => (int)$id, 'name' => $menuItem['name'], 'price' => (float)$menuItem['price'],
                'quantity' => (int)$quantity, 'note' => $note,
            ];
            $subtotal += (float)$menuItem['price'] * (int)$quantity;
        }
        $subtotal = round($subtotal, 2);
        $create = $db->prepare('INSERT INTO orders (table_id, idempotency_key, created_by, subtotal) VALUES (?, ?, ?, ?)');
        $create->execute([(int)$table, $key, $staff['id'] ?? null, $subtotal]);
        $orderId = (int)$db->lastInsertId();

        $addItem = $db->prepare(
            'INSERT INTO order_items (order_id, menu_item_id, item_name, unit_price, quantity, note) VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($normalized as $item) {
            $addItem->execute([$orderId, $item['id'], $item['name'], $item['price'], $item['quantity'], $item['note']]);
        }

        $recipes = $db->prepare(
            'SELECT ms.stock_item_id, ms.quantity_per_item, si.name, si.quantity
             FROM menu_stock ms JOIN stock_items si ON si.id = ms.stock_item_id WHERE ms.menu_item_id = ?'
        );
        $stockUpdate = $db->prepare('UPDATE stock_items SET quantity = quantity - ? WHERE id = ? AND quantity >= ?');
        $movement = $db->prepare(
            "INSERT INTO stock_movements (stock_item_id, quantity_change, reason, reference, staff_id)
             VALUES (?, ?, 'order_deduction', ?, ?)"
        );
        foreach ($normalized as $item) {
            $recipes->execute([$item['id']]);
            foreach ($recipes->fetchAll() as $recipe) {
                $deduct = (float)$recipe['quantity_per_item'] * $item['quantity'];
                if ((float)$recipe['quantity'] < $deduct) {
                    fail('Not enough ' . $recipe['name'] . ' in stock for this order.', 409);
                }
                $stockUpdate->execute([$deduct, (int)$recipe['stock_item_id'], $deduct]);
                if ($stockUpdate->rowCount() !== 1) {
                    fail('Stock changed while placing this order. Please retry.', 409);
                }
                $movement->execute([(int)$recipe['stock_item_id'], -$deduct, 'Order #' . $orderId, $staff['id'] ?? null]);
            }
        }
        if ($staff) {
            record_activity($db, (int)$staff['id'], 'Placed order #' . $orderId . ' for table ' . $table);
        }
        $db->commit();
        return ['id' => $orderId, 'duplicate' => false];
    } catch (PDOException $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $existing = $db->prepare('SELECT id FROM orders WHERE idempotency_key = ?');
        $existing->execute([$key]);
        $existingId = $existing->fetchColumn();
        if ($existingId) {
            return ['id' => (int)$existingId, 'duplicate' => true];
        }
        throw $error;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function update_order_status(PDO $db, array $data, array $staff): void
{
    $id = filter_var($data['orderId'] ?? null, FILTER_VALIDATE_INT);
    $next = $data['status'] ?? '';
    if (!$id || !is_string($next)) {
        fail('An order id and target state are required.');
    }
    $allowed = [
        'kitchen' => ['new' => 'preparing', 'preparing' => 'ready'],
        'waiter' => ['ready' => 'served'],
    ];
    $currentStates = $allowed[$staff['role']] ?? [];
    $stmt = $db->prepare('SELECT status FROM orders WHERE id = ?');
    $stmt->execute([$id]);
    $current = $stmt->fetchColumn();
    if (!$current || ($currentStates[$current] ?? null) !== $next) {
        fail('That order state transition is not allowed.', 409);
    }
    $update = $db->prepare('UPDATE orders SET status = ? WHERE id = ? AND status = ?');
    $update->execute([$next, $id, $current]);
    if ($update->rowCount() !== 1) {
        fail('The order changed; refresh and try again.', 409);
    }
    record_activity($db, (int)$staff['id'], 'Order #' . $id . ' is ' . $next);
}

function handle_request(PDO $db, string $method, string $action, array $data): void
{
    if ($method === 'GET' && $action === 'session') {
        respond(['staff' => staff_user(), 'csrf' => $_SESSION['csrf'] ?? null]);
    }
    if ($method === 'POST' && $action === 'login') {
        $email = filter_var($data['email'] ?? null, FILTER_VALIDATE_EMAIL);
        $password = $data['password'] ?? null;
        if (!$email || !is_string($password) || strlen($password) < 1 || strlen($password) > 200) {
            fail('Enter a valid email address and password.', 422);
        }
        $stmt = $db->prepare('SELECT id, name, email, password_hash, role FROM staff WHERE email = ? AND is_active = 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            fail('Email or password is incorrect.', 401);
        }
        session_regenerate_id(true);
        $_SESSION['staff'] = ['id' => (int)$user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        record_activity($db, (int)$user['id'], 'Signed in');
        respond(['staff' => $_SESSION['staff'], 'csrf' => $_SESSION['csrf']]);
    }
    if ($method === 'POST' && $action === 'logout') {
        $staff = require_role('waiter', 'kitchen', 'cashier', 'owner');
        require_csrf();
        record_activity($db, (int)$staff['id'], 'Signed out');
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        respond(['ok' => true]);
    }
    if ($method === 'GET' && $action === 'bootstrap') {
        $publicMode = isset($_GET['public']) && $_GET['public'] === '1';
        $staff = $publicMode ? null : staff_user();
        if (!$staff && !$publicMode) {
            fail('Sign in is required.', 401);
        }
        $tableId = (int)($_GET['table'] ?? 0);
        if (!$staff && $tableId && !table_exists($db, $tableId)) {
            fail('This table is not configured.', 404);
        }
        respond(html_safe_data(get_bootstrap($db, $staff, $tableId)));
    }

    if ($method !== 'POST') {
        fail('Method not allowed.', 405);
    }

    $publicActions = [
        'order', 'call', 'bill', 'feedback', 'customer-delivery', 'catering-inquiry',
        'customer-request-data', 'customer-request-reply',
    ];
    if (!in_array($action, $publicActions, true)) {
        $staff = require_role('waiter', 'kitchen', 'cashier', 'owner');
        require_csrf();
    } else {
        $staff = isset($_GET['public']) && $_GET['public'] === '1' ? null : staff_user();
    }

    if ($action === 'order') {
        if ($staff && !in_array($staff['role'], ['waiter', 'owner'], true)) {
            fail('Your account is not authorized for this action.', 403);
        }
        if (!$staff && ($data['mode'] ?? null) !== 'dine_in') {
            fail('Choose Dine in for a table order. Use Delivery to send a delivery request.');
        }
        $result = insert_order($db, $data, $staff);
        respond($result, $result['duplicate'] ? 200 : 201);
    }

    if ($action === 'call' || $action === 'bill') {
        $table = filter_var($data['table'] ?? null, FILTER_VALIDATE_INT);
        if (!$table || !table_exists($db, (int)$table)) {
            fail('Choose an active table.');
        }
        if ($action === 'call') {
            $stmt = $db->prepare("INSERT INTO table_calls (table_id) SELECT ? WHERE NOT EXISTS (SELECT 1 FROM table_calls WHERE table_id = ? AND status = 'open')");
            $stmt->execute([(int)$table, (int)$table]);
        } else {
            $stmt = $db->prepare("INSERT INTO bill_requests (table_id) SELECT ? WHERE NOT EXISTS (SELECT 1 FROM bill_requests WHERE table_id = ? AND status = 'open')");
            $stmt->execute([(int)$table, (int)$table]);
        }
        respond(['ok' => true]);
    }

    if ($action === 'feedback') {
        $rating = filter_var($data['rating'] ?? null, FILTER_VALIDATE_INT);
        $table = filter_var($data['table'] ?? null, FILTER_VALIDATE_INT);
        if (!$rating || $rating < 1 || $rating > 5 || !$table || !table_exists($db, (int)$table)) {
            fail('A valid table and rating from 1 to 5 are required.');
        }
        $name = trim((string)($data['name'] ?? 'Guest')) ?: 'Guest';
        $comment = trim((string)($data['comment'] ?? ''));
        if (mb_strlen($name) > 120 || mb_strlen($comment) > 2000) {
            fail('Feedback is too long.');
        }
        $stmt = $db->prepare('INSERT INTO feedback (table_id, customer_name, rating, comment) VALUES (?, ?, ?, ?)');
        $stmt->execute([(int)$table, $name, $rating, $comment]);
        respond(['ok' => true], 201);
    }

    if ($action === 'customer-delivery') {
        if ($staff && !in_array($staff['role'], ['waiter', 'owner'], true)) {
            fail('Your account is not authorized for this action.', 403);
        }
        if (($data['mode'] ?? null) !== 'delivery') {
            fail('Choose Delivery to submit a delivery request.');
        }
        $name = valid_text($data['name'] ?? null, 'Contact name', 120);
        $phone = valid_phone($data['phone'] ?? null);
        $address = valid_text($data['address'] ?? null, 'Delivery address', 500);
        $requestKey = valid_text($data['requestKey'] ?? null, 'Request key', 100);
        $items = $data['items'] ?? null;
        if (!is_array($items) || count($items) < 1 || count($items) > 50) {
            fail('A delivery request needs between 1 and 50 menu items.');
        }

        $db->beginTransaction();
        try {
            $existing = $db->prepare('SELECT id FROM customer_delivery_requests WHERE request_key = ?');
            $existing->execute([$requestKey]);
            $existingId = $existing->fetchColumn();
            if ($existingId) {
                $db->commit();
                respond(['id' => (int)$existingId, 'duplicate' => true]);
            }

            $normalized = [];
            $query = $db->prepare('SELECT name, is_available FROM menu_items WHERE id = ?');
            foreach ($items as $item) {
                if (!is_array($item) || !isset($item['id'], $item['quantity'])) {
                    fail('Each delivery item needs a menu item id and quantity.');
                }
                $itemId = filter_var($item['id'], FILTER_VALIDATE_INT);
                $quantity = filter_var($item['quantity'], FILTER_VALIDATE_INT);
                if (!$itemId || !$quantity || $quantity < 1 || $quantity > 20) {
                    fail('Delivery item ids and quantities are invalid.');
                }
                $query->execute([$itemId]);
                $menuItem = $query->fetch();
                if (!$menuItem || !(int)$menuItem['is_available']) {
                    fail('A selected item is sold out or no longer available.', 409);
                }
                $normalized[] = [
                    'id' => (int)$itemId,
                    'name' => $menuItem['name'],
                    'quantity' => (int)$quantity,
                ];
            }
            $stmt = $db->prepare(
                'INSERT INTO customer_delivery_requests (request_key,customer_name,phone,address,items_json) VALUES (?,?,?,?,?)'
            );
            $stmt->execute([$requestKey, $name, $phone, $address, json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            $requestId = (int)$db->lastInsertId();
            $db->commit();
        } catch (PDOException $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $existing = $db->prepare('SELECT id FROM customer_delivery_requests WHERE request_key = ?');
            $existing->execute([$requestKey]);
            $existingId = $existing->fetchColumn();
            if ($existingId) {
                respond(['id' => (int)$existingId, 'duplicate' => true]);
            }
            throw $error;
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        respond(['id' => $requestId, 'duplicate' => false], 201);
    }

    if ($action === 'catering-inquiry') {
        [$name, $phone, $eventDate, $guests, $requirements] = valid_catering_fields($data);
        $requestKey = valid_text($data['requestKey'] ?? null, 'Request key', 100);
        $existing = $db->prepare('SELECT id FROM catering_inquiries WHERE request_key = ?');
        $existing->execute([$requestKey]);
        $existingId = $existing->fetchColumn();
        if ($existingId) {
            respond(['id' => (int)$existingId, 'duplicate' => true]);
        }
        $items = valid_catering_items($db, $data['items'] ?? null);
        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                'INSERT INTO catering_inquiries (request_key,source,customer_name,phone,event_date,guest_count,requirements) VALUES (?,?,?,?,?,?,?)'
            );
            $stmt->execute([$requestKey, 'online', $name, $phone, $eventDate, $guests, $requirements]);
            $inquiryId = (int)$db->lastInsertId();
            save_catering_items($db, $inquiryId, $items);
            $db->commit();
        } catch (PDOException $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $existing->execute([$requestKey]);
            $existingId = $existing->fetchColumn();
            if ($existingId) {
                respond(['id' => (int)$existingId, 'duplicate' => true]);
            }
            throw $error;
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        respond(['id' => $inquiryId, 'duplicate' => false], 201);
    }

    if ($action === 'customer-request-data') {
        respond([
            'delivery' => customer_request_records($db, 'delivery', $data['deliveryKeys'] ?? []),
            'catering' => customer_request_records($db, 'catering', $data['cateringKeys'] ?? []),
        ]);
    }

    if ($action === 'customer-request-reply') {
        $type = $data['type'] ?? '';
        if (!in_array($type, ['delivery', 'catering'], true)) {
            fail('Choose a valid customer request.');
        }
        $requestKey = valid_text($data['requestKey'] ?? null, 'Request key', 100);
        $message = valid_text($data['message'] ?? null, 'Message', 2000);
        $table = $type === 'delivery' ? 'customer_delivery_requests' : 'catering_inquiries';
        $stmt = $db->prepare(
            'SELECT id' . ($type === 'catering' ? ', source' : '') . ' FROM ' . $table . ' WHERE request_key = ?'
        );
        $stmt->execute([$requestKey]);
        $request = $stmt->fetch();
        if (!$request) {
            fail('Customer request not found.', 404);
        }
        if ($type === 'catering' && $request['source'] !== 'online') {
            fail('This catering inquiry does not have a customer conversation.', 404);
        }
        $column = $type === 'delivery' ? 'delivery_request_id' : 'catering_inquiry_id';
        $db->prepare(
            'INSERT INTO customer_request_messages (' . $column . ',sender,message) VALUES (?,?,?)'
        )->execute([(int)$request['id'], 'customer', $message]);
        respond(['ok' => true], 201);
    }

    if ($action === 'customer-request-message') {
        require_role('owner');
        $type = $data['type'] ?? '';
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($type, ['delivery', 'catering'], true) || !$id) {
            fail('Choose a valid customer request.');
        }
        $table = $type === 'delivery' ? 'customer_delivery_requests' : 'catering_inquiries';
        $column = $type === 'delivery' ? 'delivery_request_id' : 'catering_inquiry_id';
        $exists = $db->prepare(
            'SELECT 1 FROM ' . $table . ' WHERE id = ?' . ($type === 'catering' ? " AND source = 'online'" : '')
        );
        $exists->execute([$id]);
        if (!$exists->fetchColumn()) {
            fail('Customer request not found.', 404);
        }
        $message = valid_text($data['message'] ?? null, 'Message', 2000);
        $db->prepare(
            'INSERT INTO customer_request_messages (' . $column . ',sender,message) VALUES (?,?,?)'
        )->execute([(int)$id, 'owner', $message]);
        record_activity($db, (int)$staff['id'], 'Replied to customer ' . $type . ' request #' . $id);
        respond(['ok' => true], 201);
    }

    if ($action === 'delivery-request-status') {
        require_role('owner');
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $status = $data['status'] ?? '';
        $allowed = [
            'pending' => ['confirmed', 'declined'],
            'confirmed' => ['preparing', 'declined'],
            'preparing' => ['out_for_delivery', 'declined'],
            'ready' => ['out_for_delivery', 'declined'],
            'out_for_delivery' => ['delivered'],
        ];
        $current = $db->prepare('SELECT status FROM customer_delivery_requests WHERE id = ?');
        $current->execute([$id]);
        $previous = $current->fetchColumn();
        if (!$id || !$previous || !in_array($status, $allowed[$previous] ?? [], true)) {
            fail('That delivery request state transition is not allowed.', 409);
        }
        $db->prepare('UPDATE customer_delivery_requests SET status = ? WHERE id = ?')->execute([$status, $id]);
        record_activity($db, (int)$staff['id'], 'Updated customer delivery request #' . $id . ' to ' . $status);
        respond(['ok' => true]);
    }

    if ($action === 'catering-inquiry-update') {
        require_role('owner');
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            fail('A valid catering inquiry id is required.');
        }
        $currentSql = 'SELECT status, follow_up_notes FROM catering_inquiries WHERE id = ?';
        $current = $db->prepare($currentSql);
        $current->execute([$id]);
        $previous = $current->fetch();
        if (!$previous) {
            fail('Catering inquiry not found.', 404);
        }
        $status = $data['status'] ?? $previous['status'];
        $notes = $data['followUpNotes'] ?? $previous['follow_up_notes'] ?? '';
        $allowedStatuses = ['new', 'contacted', 'quoted', 'confirmed', 'declined'];
        if ($previous['status'] === 'completed') {
            $allowedStatuses[] = 'completed';
        }
        if (!is_string($status) || !in_array($status, $allowedStatuses, true)) {
            fail('Choose New, Contacted, Quoted, Confirmed, or Declined.');
        }
        if (!is_string($notes)) {
            fail('Follow-up notes must be text.');
        }
        $notes = trim($notes);
        $notesLength = function_exists('mb_strlen') ? mb_strlen($notes, 'UTF-8') : strlen($notes);
        if ($notesLength > 3000) {
            fail('Follow-up notes may not exceed 3000 characters.');
        }
        $db->beginTransaction();
        try {
            $update = $db->prepare('UPDATE catering_inquiries SET status = ?, follow_up_notes = ? WHERE id = ?');
            $update->execute([$status, $notes !== '' ? $notes : null, $id]);
            record_activity($db, (int)$staff['id'], 'Updated catering inquiry #' . $id . ' to ' . $status);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        respond(['ok' => true]);
    }

    if ($action === 'status') {
        update_order_status($db, $data, $staff);
        respond(['ok' => true]);
    }

    if ($action === 'menu-update') {
        require_role('kitchen', 'owner');
        if (array_key_exists('price', $data) || array_key_exists('name', $data) || array_key_exists('category', $data)) {
            require_role('owner');
        }
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            fail('A valid menu item id is required.');
        }
        $hasAvailability = array_key_exists('available', $data);
        $hasPrice = array_key_exists('price', $data);
        $hasDetails = array_key_exists('name', $data) || array_key_exists('category', $data);
        if (!$hasAvailability && !$hasPrice && !$hasDetails) {
            fail('Provide a menu field to update.');
        }
        $available = null;
        if ($hasAvailability) {
            if (!is_bool($data['available']) && !in_array($data['available'], [0, 1, '0', '1'], true)) {
                fail('Availability must be true or false.');
            }
            $available = (int)(bool)$data['available'];
        }
        $price = $hasPrice ? money($data['price'], 'Price') : null;
        $newName = null;
        $categoryId = null;
        if ($hasDetails) {
            $newName = valid_text($data['name'] ?? null, 'Item name');
            $category = valid_text($data['category'] ?? null, 'Category', 80);
            $cat = $db->prepare('SELECT id FROM categories WHERE name = ?');
            $cat->execute([$category]);
            $categoryId = $cat->fetchColumn();
            if (!$categoryId) {
                fail('Select a category that exists.');
            }
            $duplicate = $db->prepare('SELECT 1 FROM menu_items WHERE category_id = ? AND name = ? AND id <> ?');
            $duplicate->execute([$categoryId, $newName, $id]);
            if ($duplicate->fetchColumn()) {
                fail('That menu item already exists in this category.', 409);
            }
        }
        $stmt = $db->prepare('SELECT name FROM menu_items WHERE id = ?');
        $stmt->execute([$id]);
        $name = $stmt->fetchColumn();
        if (!$name) {
            fail('Menu item not found.', 404);
        }
        $db->beginTransaction();
        try {
            if ($hasAvailability) {
                $update = $db->prepare('UPDATE menu_items SET is_available = ? WHERE id = ?');
                $update->execute([$available, $id]);
            }
            if ($hasPrice) {
                $update = $db->prepare('UPDATE menu_items SET price = ? WHERE id = ?');
                $update->execute([$price, $id]);
            }
            if ($hasDetails) {
                $update = $db->prepare('UPDATE menu_items SET name = ?, category_id = ? WHERE id = ?');
                $update->execute([$newName, $categoryId, $id]);
                $name = $newName;
            }
            record_activity($db, (int)$staff['id'], 'Updated menu item ' . $name);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        respond(['ok' => true]);
    }

    if ($action === 'menu-create') {
        require_role('owner');
        $name = valid_text($data['name'] ?? null, 'Item name');
        $category = valid_text($data['category'] ?? null, 'Category', 80);
        $price = money($data['price'] ?? null, 'Price');
        $cat = $db->prepare('SELECT id FROM categories WHERE name = ?');
        $cat->execute([$category]);
        $categoryId = $cat->fetchColumn();
        if (!$categoryId) {
            fail('Select a category that exists.');
        }
        $duplicate = $db->prepare('SELECT 1 FROM menu_items WHERE category_id = ? AND name = ?');
        $duplicate->execute([$categoryId, $name]);
        if ($duplicate->fetchColumn()) {
            fail('That menu item already exists in this category.', 409);
        }
        $stmt = $db->prepare('INSERT INTO menu_items (category_id, name, price) VALUES (?, ?, ?)');
        $stmt->execute([$categoryId, $name, $price]);
        $menuId = (int)$db->lastInsertId();
        record_activity($db, (int)$staff['id'], 'Added menu item ' . $name);
        respond(['id' => $menuId], 201);
    }

    if ($action === 'move') {
        require_role('waiter', 'owner');
        $from = filter_var($data['from'] ?? null, FILTER_VALIDATE_INT);
        $to = filter_var($data['to'] ?? null, FILTER_VALIDATE_INT);
        if (!$from || !$to || $from === $to || !table_exists($db, $from) || !table_exists($db, $to)) {
            fail('Select two different active tables.');
        }
        $db->beginTransaction();
        try {
            if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $lock = $db->prepare('SELECT id FROM dining_tables WHERE id IN (?,?) ORDER BY id FOR UPDATE');
                $lock->execute([$from, $to]);
                $lock->fetchAll();
            }
            $stmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE table_id = ? AND status NOT IN ('paid','cancelled','refunded')");
            $stmt->execute([$to]);
            if ((int)$stmt->fetchColumn() > 0) {
                fail('The destination table is not free.', 409);
            }
            $update = $db->prepare("UPDATE orders SET table_id = ? WHERE table_id = ? AND status NOT IN ('paid','cancelled','refunded')");
            $update->execute([$to, $from]);
            $db->prepare("UPDATE bill_requests SET table_id = ? WHERE table_id = ? AND status = 'open'")->execute([$to, $from]);
            $db->prepare("UPDATE table_calls SET table_id = ? WHERE table_id = ? AND status = 'open'")->execute([$to, $from]);
            record_activity($db, (int)$staff['id'], 'Moved table ' . $from . ' to ' . $to);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        respond(['ok' => true]);
    }

    if ($action === 'close-calls') {
        require_role('waiter', 'owner');
        $db->exec("UPDATE table_calls SET status = 'closed' WHERE status = 'open'");
        respond(['ok' => true]);
    }

    if ($action === 'payment') {
        require_role('cashier');
        $id = filter_var($data['orderId'] ?? null, FILTER_VALIDATE_INT);
        $method = strtolower((string)($data['method'] ?? ''));
        $discountType = strtolower((string)($data['discountType'] ?? 'none'));
        if (!$id || !in_array($method, ['cash', 'gcash', 'card'], true) || !in_array($discountType, ['none', 'senior', 'pwd'], true)) {
            fail('Choose a valid order, payment method and discount type.');
        }
        $db->beginTransaction();
        try {
            $orderSql = "SELECT id, status, subtotal FROM orders WHERE id = ?";
            if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $orderSql .= ' FOR UPDATE';
            }
            $stmt = $db->prepare($orderSql);
            $stmt->execute([$id]);
            $order = $stmt->fetch();
            if (!$order || $order['status'] !== 'served') {
                fail('Only served orders can be paid.', 409);
            }
            $existing = $db->prepare("SELECT id FROM payments WHERE order_id = ? AND kind = 'sale'");
            $existing->execute([$id]);
            if ($existing->fetchColumn()) {
                fail('This order already has a payment.', 409);
            }
            $subtotal = (float)$order['subtotal'];
            $discount = 0.0;
            if ($discountType !== 'none') {
                $customerName = valid_text($data['customerName'] ?? null, 'Name on ID', 120);
                $idNumber = valid_text($data['idNumber'] ?? null, 'ID number', 80);
                $discount = round($subtotal * 0.20, 2);
            } else {
                $customerName = '';
                $idNumber = '';
            }
            $due = round($subtotal - $discount, 2);
            $tendered = money($data['tendered'] ?? $due, 'Amount tendered');
            if ($method !== 'cash' && $tendered < $due) {
                fail('Payment tendered is less than the amount due.', 422);
            }
            if ($method === 'cash' && $tendered < $due) {
                fail('Cash received is less than the total.', 422);
            }
            $change = $method === 'cash' ? round($tendered - $due, 2) : 0.0;
            $stmt = $db->prepare(
                "INSERT INTO payments (order_id,kind,method,subtotal,discount_amount,amount,tendered,change_amount,staff_id)
                 VALUES (?,'sale',?,?,?,?,?,?,?)"
            );
            $stmt->execute([$id, $method, $subtotal, $discount, $due, $tendered, $change, $staff['id']]);
            if ($discount > 0) {
                $stmt = $db->prepare(
                    'INSERT INTO discounts (order_id,type,customer_name,id_number,amount,staff_id) VALUES (?,?,?,?,?,?)'
                );
                $stmt->execute([$id, $discountType, $customerName, $idNumber, $discount, $staff['id']]);
            }
            $db->prepare("UPDATE orders SET status = 'paid' WHERE id = ? AND status = 'served'")->execute([$id]);
            $db->prepare("UPDATE bill_requests SET status = 'closed' WHERE table_id = (SELECT table_id FROM orders WHERE id = ?) AND status = 'open'")->execute([$id]);
            record_activity($db, (int)$staff['id'], 'Payment for order #' . $id . ' (' . strtoupper($method) . ')');
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        respond(['subtotal' => $subtotal, 'discount' => $discount, 'due' => $due, 'tendered' => $tendered, 'change' => $change], 201);
    }

    if ($action === 'refund' || $action === 'void') {
        require_role('cashier', 'owner');
        $id = filter_var($data['orderId'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            fail('A valid order id is required.');
        }
        $db->beginTransaction();
        try {
            $orderSql = 'SELECT status FROM orders WHERE id = ?';
            if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $orderSql .= ' FOR UPDATE';
            }
            $orderStatus = $db->prepare($orderSql);
            $orderStatus->execute([$id]);
            $currentStatus = $orderStatus->fetchColumn();
            if (!$currentStatus || in_array($currentStatus, ['cancelled', 'refunded'], true)) {
                fail('This order cannot be voided or refunded.', 409);
            }
            $stmt = $db->prepare("SELECT p.* FROM payments p WHERE p.order_id = ? AND p.kind = 'sale' ORDER BY p.id LIMIT 1");
            $stmt->execute([$id]);
            $sale = $stmt->fetch();
            if ($action === 'refund' && (!$sale || $sale['kind'] !== 'sale')) {
                fail('No completed sale exists to refund.', 409);
            }
            if ($action === 'void' && $sale) {
                fail('A completed sale must be refunded, not voided.', 409);
            }
            $hasVoid = $db->prepare("SELECT 1 FROM payments WHERE order_id = ? AND kind IN ('void','refund')");
            $hasVoid->execute([$id]);
            if ($hasVoid->fetchColumn()) {
                fail('This order was already voided or refunded.', 409);
            }
            if ($action === 'refund') {
                $stmt = $db->prepare(
                    "INSERT INTO payments (order_id,kind,method,subtotal,discount_amount,amount,tendered,reference_payment_id,staff_id)
                     VALUES (?,'refund',?,?,?,?,?,?,?)"
                );
                $stmt->execute([$id, $sale['method'], $sale['subtotal'], $sale['discount_amount'], $sale['amount'], $sale['amount'], $sale['id'], $staff['id']]);
                $db->prepare("UPDATE orders SET status = 'refunded' WHERE id = ?")->execute([$id]);
            } else {
                $stmt = $db->prepare(
                    "INSERT INTO payments (order_id,kind,method,subtotal,amount,tendered,staff_id)
                     VALUES (?,'void','cash',0,0,0,?)"
                );
                $stmt->execute([$id, $staff['id']]);
                $deductions = $db->prepare(
                    "SELECT stock_item_id, -SUM(quantity_change) AS quantity
                     FROM stock_movements WHERE reason = 'order_deduction' AND reference = ?
                     GROUP BY stock_item_id"
                );
                $deductions->execute(['Order #' . $id]);
                $restore = $db->prepare('UPDATE stock_items SET quantity = quantity + ? WHERE id = ?');
                $movement = $db->prepare(
                    "INSERT INTO stock_movements (stock_item_id,quantity_change,reason,reference,staff_id)
                     VALUES (?,?,'adjustment',?,?)"
                );
                foreach ($deductions->fetchAll() as $row) {
                    $restore->execute([$row['quantity'], $row['stock_item_id']]);
                    $movement->execute([$row['stock_item_id'], $row['quantity'], 'Void order #' . $id, $staff['id']]);
                }
                $db->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ? AND status NOT IN ('paid','refunded')")->execute([$id]);
            }
            record_activity($db, (int)$staff['id'], ucfirst($action) . ' order #' . $id);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        respond(['ok' => true]);
    }

    if ($action === 'shift-close') {
        require_role('cashier');
        $opening = money($data['openingFloat'] ?? 0, 'Opening float');
        $counted = money($data['countedCash'] ?? null, 'Cash counted');
        $stmt = $db->prepare('SELECT MAX(closed_at) FROM shifts WHERE staff_id = ?');
        $stmt->execute([$staff['id']]);
        $lastClose = $stmt->fetchColumn();
        $stmt = $db->prepare(
            "SELECT COALESCE(SUM(CASE WHEN kind = 'sale' THEN amount WHEN kind = 'refund' THEN -amount ELSE 0 END),0)
             FROM payments WHERE method = 'cash' AND staff_id = ?
               AND created_at > COALESCE(?, '1970-01-01 00:00:00')"
        );
        $stmt->execute([$staff['id'], $lastClose]);
        $expected = round($opening + (float)$stmt->fetchColumn(), 2);
        $difference = round($counted - $expected, 2);
        $stmt = $db->prepare('INSERT INTO shifts (staff_id,opening_float,expected_cash,counted_cash,difference_amount) VALUES (?,?,?,?,?)');
        $stmt->execute([$staff['id'], $opening, $expected, $counted, $difference]);
        record_activity($db, (int)$staff['id'], 'Closed shift; counted cash ' . number_format($counted, 2));
        respond(['expectedCash' => $expected, 'difference' => $difference], 201);
    }

    if ($action === 'stock-add' || $action === 'waste') {
        require_role($action === 'waste' ? 'kitchen' : 'owner');
        $stockName = valid_text($data['stock'] ?? null, 'Stock item', 120);
        $amount = money($data['amount'] ?? null, 'Amount', 0.001);
        $stmt = $db->prepare('SELECT id,quantity FROM stock_items WHERE name = ?');
        $stmt->execute([$stockName]);
        $stock = $stmt->fetch();
        if (!$stock) {
            fail('Stock item not found.', 404);
        }
        $change = $action === 'waste' ? -$amount : $amount;
        $reason = $action === 'waste' ? 'waste' : 'restock';
        $reference = $action === 'waste' ? valid_text($data['reason'] ?? null, 'Waste reason', 120) : null;
        $db->beginTransaction();
        try {
            $update = $action === 'waste'
                ? $db->prepare('UPDATE stock_items SET quantity = quantity - ? WHERE id = ? AND quantity >= ?')
                : $db->prepare('UPDATE stock_items SET quantity = quantity + ? WHERE id = ?');
            if ($action === 'waste') {
                $update->execute([$amount, $stock['id'], $amount]);
            } else {
                $update->execute([$amount, $stock['id']]);
            }
            if ($update->rowCount() !== 1) {
                fail('Waste amount exceeds stock on hand.', 409);
            }
            $stmt = $db->prepare('INSERT INTO stock_movements (stock_item_id,quantity_change,reason,reference,staff_id) VALUES (?,?,?,?,?)');
            $stmt->execute([$stock['id'], $change, $reason, $reference, $staff['id']]);
            record_activity($db, (int)$staff['id'], ucfirst($action) . ' stock: ' . $stockName);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        respond(['ok' => true]);
    }

    if ($action === 'stock-minimum') {
        require_role('owner');
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $minimum = money($data['minimum'] ?? null, 'Minimum quantity');
        if (!$id) {
            fail('A valid stock item id is required.');
        }
        $stmt = $db->prepare('UPDATE stock_items SET minimum_quantity = ? WHERE id = ?');
        $stmt->execute([$minimum, $id]);
        if ($stmt->rowCount() === 0) {
            $exists = $db->prepare('SELECT 1 FROM stock_items WHERE id = ? AND minimum_quantity = ?');
            $exists->execute([$id, $minimum]);
            if (!$exists->fetchColumn()) {
                fail('Stock item not found.', 404);
            }
        }
        record_activity($db, (int)$staff['id'], 'Updated stock minimum for item #' . $id);
        respond(['ok' => true]);
    }

    if ($action === 'recipe-set') {
        require_role('owner');
        $menuId = filter_var($data['menuItemId'] ?? null, FILTER_VALIDATE_INT);
        $stockName = valid_text($data['stock'] ?? null, 'Stock item', 120);
        $quantity = money($data['quantity'] ?? null, 'Quantity per menu item', 0.001);
        $menu = $db->prepare('SELECT 1 FROM menu_items WHERE id = ?');
        $menu->execute([$menuId]);
        $stock = $db->prepare('SELECT id FROM stock_items WHERE name = ?');
        $stock->execute([$stockName]);
        $stockId = $stock->fetchColumn();
        if (!$menuId || !$menu->fetchColumn() || !$stockId) {
            fail('Choose an existing menu item and stock item.');
        }
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $db->prepare(
                'INSERT INTO menu_stock (menu_item_id,stock_item_id,quantity_per_item) VALUES (?,?,?)
                 ON CONFLICT(menu_item_id,stock_item_id) DO UPDATE SET quantity_per_item = excluded.quantity_per_item'
            );
        } else {
            $stmt = $db->prepare(
                'INSERT INTO menu_stock (menu_item_id,stock_item_id,quantity_per_item) VALUES (?,?,?)
                 ON DUPLICATE KEY UPDATE quantity_per_item = VALUES(quantity_per_item)'
            );
        }
        $stmt->execute([$menuId, $stockId, $quantity]);
        record_activity($db, (int)$staff['id'], 'Updated stock recipe for menu item #' . $menuId);
        respond(['ok' => true]);
    }

    if ($action === 'setting') {
        require_role('owner');
        $key = (string)($data['key'] ?? '');
        if (!in_array($key, ['vat', 'sound', 'backup', 'qr'], true) || !in_array((string)($data['value'] ?? ''), ['0', '1'], true)) {
            fail('Setting value is invalid.');
        }
        $stmt = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? $db->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value')
            : $db->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $stmt->execute([$key, (string)$data['value']]);
        record_activity($db, (int)$staff['id'], 'Changed setting ' . $key);
        respond(['ok' => true]);
    }

    if ($action === 'staff-create') {
        require_role('owner');
        $name = valid_text($data['name'] ?? null, 'Name', 120);
        $email = filter_var($data['email'] ?? null, FILTER_VALIDATE_EMAIL);
        $password = $data['password'] ?? null;
        $role = $data['role'] ?? '';
        if (!$email || !is_string($password) || strlen($password) < 12 || strlen($password) > 200
            || !in_array($role, ['waiter', 'kitchen', 'cashier', 'owner'], true)) {
            fail('Use a valid email, role and password of at least 12 characters.');
        }
        $existing = $db->prepare('SELECT 1 FROM staff WHERE email = ?');
        $existing->execute([$email]);
        if ($existing->fetchColumn()) {
            fail('A staff account already uses that email address.', 409);
        }
        $stmt = $db->prepare('INSERT INTO staff (name,email,password_hash,role) VALUES (?,?,?,?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
        $staffId = (int)$db->lastInsertId();
        record_activity($db, (int)$staff['id'], 'Created staff account ' . $email);
        respond(['id' => $staffId], 201);
    }

    if ($action === 'delivery-status') {
        require_role('owner');
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $status = $data['status'] ?? '';
        if (!$id || !in_array($status, ['preparing', 'ready', 'delivered', 'cancelled'], true)) {
            fail('Delivery id or status is invalid.');
        }
        $current = $db->prepare('SELECT status FROM deliveries WHERE id = ?');
        $current->execute([$id]);
        $previous = $current->fetchColumn();
        $next = ['preparing' => 'ready', 'ready' => 'delivered'];
        if (!$previous || ($next[$previous] ?? null) !== $status) {
            fail('That delivery state transition is not allowed.', 409);
        }
        $stmt = $db->prepare('UPDATE deliveries SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
        if (!$stmt->rowCount()) {
            fail('Delivery not found or unchanged.', 404);
        }
        record_activity($db, (int)$staff['id'], 'Updated delivery #' . $id);
        respond(['ok' => true]);
    }

    if ($action === 'delivery-create') {
        require_role('owner');
        $name = valid_text($data['name'] ?? null, 'Delivery name', 120);
        $details = valid_text($data['details'] ?? null, 'Delivery details', 1000);
        $stmt = $db->prepare('INSERT INTO deliveries (name,details) VALUES (?,?)');
        $stmt->execute([$name, $details]);
        $deliveryId = (int)$db->lastInsertId();
        record_activity($db, (int)$staff['id'], 'Created delivery ' . $name);
        respond(['id' => $deliveryId], 201);
    }

    if ($action === 'catering-create') {
        require_role('owner');
        [$name, $phone, $eventDate, $guests, $requirements] = valid_catering_fields($data);
        $items = valid_catering_items($db, $data['items'] ?? null);
        $requestKey = 'staff-' . bin2hex(random_bytes(16));
        $notes = $data['followUpNotes'] ?? '';
        if (!is_string($notes)) {
            fail('Follow-up notes must be text.');
        }
        $notes = trim($notes);
        $notesLength = function_exists('mb_strlen') ? mb_strlen($notes, 'UTF-8') : strlen($notes);
        if ($notesLength > 3000) {
            fail('Follow-up notes may not exceed 3000 characters.');
        }
        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                'INSERT INTO catering_inquiries (request_key,source,customer_name,phone,event_date,guest_count,requirements,follow_up_notes) VALUES (?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([$requestKey, 'staff', $name, $phone, $eventDate, $guests, $requirements, $notes !== '' ? $notes : null]);
            $inquiryId = (int)$db->lastInsertId();
            save_catering_items($db, $inquiryId, $items);
            record_activity($db, (int)$staff['id'], 'Added staff catering inquiry #' . $inquiryId);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        respond(['id' => $inquiryId], 201);
    }

    fail('Unknown API action.', 404);
}

$secureSetting = strtolower((string)app_config('LANAY_SESSION_SECURE', 'auto'));
if (!in_array($secureSetting, ['auto', '1', '0'], true)) {
    error_log('LANAY_SESSION_SECURE must be auto, 1, or 0.');
    fail('The server session configuration is invalid.', 500);
}
$secure = $secureSetting === '1' || ($secureSetting === 'auto' && request_uses_https());
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('LANAYSESSID');
session_set_cookie_params([
    'httponly' => true,
    'secure' => $secure,
    'samesite' => 'Lax',
    'path' => app_base_path(),
]);
session_start();

try {
    $db = database();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string)($_GET['action'] ?? '');
    handle_request($db, $method, $action, $method === 'POST' ? input() : []);
} catch (PDOException $error) {
    error_log('Lanay API database failure: ' . $error->getMessage());
    fail('The database request could not be completed.', 500);
} catch (Throwable $error) {
    error_log('Lanay API failure: ' . $error->getMessage());
    fail('The request could not be completed.', 500);
}
