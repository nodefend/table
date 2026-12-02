<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../backend/middleware/staff_auth.php';
require_once __DIR__ . '/../../../backend/helpers/events.php';

const STAFF_ORDER_STATUSES = ['open', 'completed', 'cancelled'];
const STAFF_ORDER_MAX_AMOUNT = 999_999_999_999;

// Đọc cả order và items trong một snapshot, theo đúng phạm vi chi nhánh.
function staff_read_orders(PDO $pdo, int $branchId, array $filters): array
{
    $sql = 'SELECT o.id, t.branch_id, o.table_id, o.reservation_id, o.status, o.subtotal_amount,
                   o.vip_rate, o.vip_fee, o.total_amount, o.created_at, o.updated_at,
                   i.menu_item_id, i.quantity, i.unit_price
            FROM orders AS o
            JOIN restaurant_tables AS t ON t.id = o.table_id
            LEFT JOIN order_items AS i ON i.order_id = o.id
            WHERE t.branch_id = ?';
    // Filter chỉ được tạo từ các tên cột cố định trong endpoint.
    foreach ($filters as $field => $value) {
        $sql .= " AND o.$field = ?";
    }
    $query = $pdo->prepare($sql . ' ORDER BY o.id DESC, i.id');
    $query->execute([$branchId, ...array_values($filters)]);

    $orders = [];
    $utc = new DateTimeZone('UTC');
    foreach ($query as $row) {
        $id = (int)$row['id'];
        if (!isset($orders[$id])) {
            $orders[$id] = [
                'id' => $id,
                'branch_id' => (int)$row['branch_id'],
                'table_id' => (int)$row['table_id'],
                'reservation_id' => (int)$row['reservation_id'],
                'status' => $row['status'],
                'subtotal_amount' => (int)$row['subtotal_amount'],
                'vip_rate' => (int)$row['vip_rate'],
                'vip_fee' => (int)$row['vip_fee'],
                'total_amount' => (int)$row['total_amount'],
                'items' => [],
                'created_at' => (new DateTimeImmutable($row['created_at'], $utc))->format('Y-m-d\TH:i:s.u\Z'),
                'updated_at' => (new DateTimeImmutable($row['updated_at'], $utc))->format('Y-m-d\TH:i:s.u\Z'),
            ];
        }
        if ($row['menu_item_id'] !== null) {
            $orders[$id]['items'][] = [
                'menu_item_id' => (int)$row['menu_item_id'],
                'quantity' => (int)$row['quantity'],
                'unit_price' => (int)$row['unit_price'],
            ];
        }
    }
    return array_values($orders);
}

// Kiểm tra quyền trên chi nhánh lưu trong DB của chính thực thể.
function staff_order_assert_scope(int $branchId, mixed $actualBranch): void
{
    if ($actualBranch !== false && (int)$actualBranch !== $branchId) {
        throw new ApiException(403, 'FORBIDDEN', 'Bạn không có quyền truy cập dữ liệu của chi nhánh này.');
    }
}

function staff_order_lock_table(PDO $pdo, int $branchId, int $tableId): array
{
    $query = $pdo->prepare('SELECT branch_id, area_type, physical_status
        FROM restaurant_tables WHERE id = ? FOR UPDATE');
    $query->execute([$tableId]);
    $table = $query->fetch();
    if ($table === false) {
        throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy bàn.');
    }
    staff_order_assert_scope($branchId, $table['branch_id']);
    return $table;
}

function staff_order_quantities(mixed $items): array
{
    if (!is_array($items) || !array_is_list($items) || $items === []) {
        invalid_field('items', 'Chọn ít nhất một món.');
    }

    $quantities = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            invalid_field('items', 'Mỗi món phải có menu_item_id và quantity.');
        }
        validate_fields($item, ['menu_item_id', 'quantity'], ['menu_item_id', 'quantity']);
        $id = validate_id($item['menu_item_id'], 'menu_item_id');
        if (isset($quantities[$id])) {
            invalid_field('items', 'Mỗi món chỉ xuất hiện một lần trong đơn.');
        }
        $quantities[$id] = validate_int($item['quantity'], 'quantity', 1, 4_294_967_295);
    }
    ksort($quantities, SORT_NUMERIC);
    return $quantities;
}

function staff_create_order(PDO $pdo, int $branchId, int $userId, array $input): array
{
    $fields = ['table_id', 'reservation_id', 'items'];
    validate_fields($input, $fields, $fields);
    $tableId = validate_id($input['table_id'], 'table_id');
    $reservationId = validate_id($input['reservation_id'], 'reservation_id');
    $quantities = staff_order_quantities($input['items']);

    // Đọc dữ liệu mới nhất đã commit, giống tables.php và reservations.php.
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    return db_transaction($pdo, function (PDO $pdo) use ($branchId, $userId, $tableId, $reservationId, $quantities): array {
        // Khóa bàn trước rồi khóa lượt đặt, cùng thứ tự với quy trình hoàn thành lượt đặt.
        $table = staff_order_lock_table($pdo, $branchId, $tableId);
        $scope = $pdo->prepare('SELECT r.table_id, t.branch_id FROM reservations AS r
            JOIN restaurant_tables AS t ON t.id = r.table_id WHERE r.id = ?');
        $scope->execute([$reservationId]);
        $booking = $scope->fetch();
        if ($booking === false) {
            throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy lượt đặt.');
        }
        staff_order_assert_scope($branchId, $booking['branch_id']);
        if ((int)$booking['table_id'] !== $tableId) {
            invalid_field('reservation_id', 'Lượt đặt phải thuộc bàn đã chọn.');
        }

        $reservation = $pdo->prepare('SELECT status FROM reservations
            WHERE table_id = ? AND id = ? FOR UPDATE');
        $reservation->execute([$tableId, $reservationId]);
        $status = $reservation->fetchColumn();
        if ($status === false) {
            throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy lượt đặt trên bàn đã chọn.');
        }
        if ($status !== 'checked_in') {
            throw new ApiException(409, 'INVALID_STATE_TRANSITION', 'Chỉ tạo đơn cho lượt đặt đã check-in.');
        }
        if ($table['physical_status'] !== 'occupied') {
            throw new ApiException(409, 'TABLE_UNAVAILABLE', 'Bàn chưa ở trạng thái đang phục vụ.');
        }

        $menu = $pdo->prepare('SELECT m.price FROM menu_items AS m
            JOIN menu_categories AS c ON c.id = m.category_id
            JOIN cuisines AS cu ON cu.id = m.cuisine_id
            WHERE m.id = ? AND m.is_available = 1 AND c.is_active = 1 AND cu.is_active = 1
            LOCK IN SHARE MODE');
        $prices = [];
        $subtotal = 0;
        foreach ($quantities as $menuId => $quantity) {
            $menu->execute([$menuId]);
            $price = $menu->fetchColumn();
            if ($price === false) {
                invalid_field('items', 'Đơn có món không tồn tại hoặc hiện không phục vụ.');
            }
            $unitPrice = (int)$price;
            if ($unitPrice > intdiv(STAFF_ORDER_MAX_AMOUNT - $subtotal, $quantity)) {
                invalid_field('items', 'Số tiền vượt giới hạn của một đơn.');
            }
            $prices[$menuId] = $unitPrice;
            $subtotal += $quantity * $unitPrice;
        }
        $vipRate = $table['area_type'] === 'vip' ? 5 : 0;
        // Làm tròn nửa lên bằng số nguyên VND, đồng nhất với ROUND() trong schema.
        $vipFee = intdiv($subtotal * $vipRate + 50, 100);
        $total = $subtotal + $vipFee;
        if ($total > STAFF_ORDER_MAX_AMOUNT) {
            invalid_field('items', 'Tổng tiền sau phụ phí vượt giới hạn của một đơn.');
        }

        $order = $pdo->prepare("INSERT INTO orders
            (table_id, reservation_id, created_by, status, subtotal_amount, vip_rate, vip_fee, total_amount,
             created_at, updated_at)
            VALUES (?, ?, ?, 'open', ?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))");
        $order->execute([$tableId, $reservationId, $userId, $subtotal, $vipRate, $vipFee, $total]);
        $id = (int)$pdo->lastInsertId();

        $item = $pdo->prepare('INSERT INTO order_items
            (order_id, menu_item_id, quantity, unit_price, created_at, updated_at)
            VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))');
        foreach ($quantities as $menuId => $quantity) {
            $item->execute([$id, $menuId, $quantity, $prices[$menuId]]);
        }

        $result = staff_read_orders($pdo, $branchId, ['id' => $id])[0];
        append_event($pdo, $branchId, 'order.created', $id, [
            'table_id' => $tableId, 'reservation_id' => $reservationId, 'status' => 'open',
        ]);
        return $result;
    });
}

function staff_update_order(PDO $pdo, int $branchId, int $id, string $status): array
{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    return db_transaction($pdo, function (PDO $pdo) use ($branchId, $id, $status): array {
        // table_id của order cố định. Tra bàn trước để lấy khóa bàn rồi mới khóa order.
        $lookup = $pdo->prepare('SELECT table_id FROM orders WHERE id = ?');
        $lookup->execute([$id]);
        $tableId = $lookup->fetchColumn();
        if ($tableId === false) {
            throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy đơn gọi món.');
        }
        $tableId = (int)$tableId;
        staff_order_lock_table($pdo, $branchId, $tableId);
        $lock = $pdo->prepare('SELECT reservation_id, status FROM orders WHERE id = ? FOR UPDATE');
        $lock->execute([$id]);
        $order = $lock->fetch();
        if ($order === false) {
            throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy đơn gọi món.');
        }
        if ($order['status'] !== 'open' || $status === 'open') {
            throw new ApiException(409, 'INVALID_STATE_TRANSITION', 'Chỉ đơn đang mở mới được hoàn thành hoặc hủy.');
        }
        $update = $pdo->prepare('UPDATE orders SET status = ?, updated_at = UTC_TIMESTAMP(6) WHERE id = ?');
        $update->execute([$status, $id]);

        $result = staff_read_orders($pdo, $branchId, ['id' => $id])[0];
        append_event($pdo, $branchId, 'order.updated', $id, [
            'table_id' => $tableId, 'reservation_id' => (int)$order['reservation_id'], 'status' => $status,
        ]);
        return $result;
    });
}

api_run(function (): void {
    $method = api_require_method('GET', 'POST', 'PATCH');
    $user = staff_require_user();
    if ($method !== 'GET') {
        staff_require_csrf();
    }
    session_write_close();
    // Chỉ nhận tham số query có trong API Contract; tham số lạ trả 422 như tables.php.
    $allowed = match ($method) {
        'GET' => ['branch_id', 'table_id', 'reservation_id', 'status'],
        'POST' => ['branch_id'],
        'PATCH' => ['branch_id', 'id'],
    };
    validate_fields($_GET, $allowed, $method === 'PATCH' ? ['id'] : []);
    $branchId = staff_require_branch($user, $_GET['branch_id'] ?? null);
    $pdo = db();

    if ($method === 'GET') {
        $filters = [];
        $scopeQueries = [
            'table_id' => ['SELECT branch_id FROM restaurant_tables WHERE id = ?', 'Không tìm thấy bàn.'],
            'reservation_id' => ['SELECT t.branch_id FROM reservations AS r
                JOIN restaurant_tables AS t ON t.id = r.table_id WHERE r.id = ?', 'Không tìm thấy lượt đặt.'],
        ];
        foreach ($scopeQueries as $field => [$sql, $notFound]) {
            if (isset($_GET[$field])) {
                $filters[$field] = validate_id($_GET[$field], $field);
                $scope = $pdo->prepare($sql);
                $scope->execute([$filters[$field]]);
                $owner = $scope->fetchColumn();
                // Thực thể không tồn tại: 404, cùng cách xử lý với tables.php/reservations.php.
                if ($owner === false) {
                    throw new ApiException(404, 'NOT_FOUND', $notFound);
                }
                staff_order_assert_scope($branchId, $owner);
            }
        }
        if (isset($_GET['status'])) {
            $filters['status'] = validate_enum($_GET['status'], 'status', STAFF_ORDER_STATUSES);
        }
        api_success(staff_read_orders($pdo, $branchId, $filters));
        return;
    }

    $input = json_body();
    if ($method === 'POST') {
        api_success(staff_create_order($pdo, $branchId, $user['id'], $input), 'Created', 201);
        return;
    }

    $id = validate_id($_GET['id']);
    validate_fields($input, ['status'], ['status']);
    $status = validate_enum($input['status'], 'status', STAFF_ORDER_STATUSES);
    api_success(staff_update_order($pdo, $branchId, $id, $status));
});
