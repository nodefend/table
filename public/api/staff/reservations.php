<?php
declare(strict_types=1);

// Staff API: GET danh sách, PATCH trạng thái. Không tạo đơn từ Staff.
$backend = dirname(__DIR__, 3) . '/backend';
require_once $backend . '/config/database.php';
require_once $backend . '/middleware/staff_auth.php';
require_once $backend . '/helpers/events.php';

/** SELECT chung cho ReservationStaff, chỉ gọi sau khi xác định scope. */
function staff_reservation_select(): string
{
    return 'SELECT r.id, r.reservation_code, t.branch_id, b.name AS branch_name, b.city,
                   r.table_id, t.table_number, t.area_type, a.name AS area_name,
                   r.party_size, r.start_at, r.end_at, r.status, r.customer_name,
                   r.note, r.phone, r.created_at, r.updated_at
            FROM reservations r
            JOIN restaurant_tables t ON t.id = r.table_id
            JOIN restaurant_areas a ON a.id = t.area_id AND a.branch_id = t.branch_id
            JOIN branches b ON b.id = t.branch_id';
}

function staff_reservation_json(array $row): array
{
    foreach (['id', 'branch_id', 'table_id', 'party_size'] as $key) {
        $row[$key] = (int)$row[$key];
    }
    // DATETIME trong MySQL là UTC; JSON có hậu tố Z, phone giữ dạng chuỗi.
    foreach (['start_at', 'end_at', 'created_at', 'updated_at'] as $key) {
        $row[$key] = (new DateTimeImmutable($row[$key], new DateTimeZone('UTC')))
            ->format('Y-m-d\TH:i:s.u\Z');
    }
    return $row;
}

function staff_reservation_statuses(): array
{
    return ['pending', 'confirmed', 'checked_in', 'completed', 'cancelled'];
}

/** GET: lọc ngày theo giờ Việt Nam, sau đó đổi biên ngày sang UTC. */
function list_staff_reservations(PDO $pdo, int $branchId, array $query): array
{
    $sql = staff_reservation_select() . ' WHERE t.branch_id = ? AND b.is_active = 1';
    $params = [$branchId];
    if (isset($query['status'])) {
        $sql .= ' AND r.status = ?';
        $params[] = validate_enum($query['status'], 'status', staff_reservation_statuses());
    }
    if (isset($query['date'])) {
        $date = validate_date($query['date']);
        $local = new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone('Asia/Ho_Chi_Minh'));
        $utc = new DateTimeZone('UTC');
        $sql .= ' AND r.start_at >= ? AND r.start_at < ?';
        $params[] = $local->setTimezone($utc)->format('Y-m-d H:i:s.u');
        $params[] = $local->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s.u');
    }
    if (isset($query['table_id'])) {
        $tableId = validate_id($query['table_id'], 'table_id');
        $check = $pdo->prepare('SELECT branch_id FROM restaurant_tables WHERE id = ?');
        $check->execute([$tableId]);
        $scope = $check->fetchColumn();
        if ($scope === false) throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy bàn.');
        if ((int)$scope !== $branchId) throw new ApiException(403, 'FORBIDDEN', 'Bàn không thuộc chi nhánh được phép.');
        $sql .= ' AND r.table_id = ?';
        $params[] = $tableId;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY r.start_at, r.id');
    $stmt->execute($params);
    return array_map('staff_reservation_json', $stmt->fetchAll());
}

/** PATCH: mọi writer phải khóa bàn trước, rồi reservation/order, rồi event. */
function update_staff_reservation(PDO $pdo, int $branchId, int $id, string $target): array
{
    // Chỉ xác định bàn để lấy khóa đúng thứ tự. Không dùng dữ liệu đọc này để quyết định trạng thái.
    $stmt = $pdo->prepare('SELECT r.table_id, t.branch_id FROM reservations r
                            JOIN restaurant_tables t ON t.id = r.table_id WHERE r.id = ?');
    $stmt->execute([$id]);
    $locator = $stmt->fetch();
    if (!$locator) throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy lượt đặt bàn.');
    if ((int)$locator['branch_id'] !== $branchId) throw new ApiException(403, 'FORBIDDEN', 'Lượt đặt không thuộc chi nhánh được phép.');
    $tableId = (int)$locator['table_id'];

    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    return db_transaction($pdo, function (PDO $pdo) use ($branchId, $id, $target, $tableId): array {
        $stmt = $pdo->prepare('SELECT id, branch_id, area_id, area_type, capacity, physical_status
                               FROM restaurant_tables WHERE id = ? FOR UPDATE');
        $stmt->execute([$tableId]);
        $table = $stmt->fetch();
        if (!$table) throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy bàn.');
        if ((int)$table['branch_id'] !== $branchId) throw new ApiException(403, 'FORBIDDEN', 'Bàn không thuộc chi nhánh được phép.');

        // Giữ thứ tự khóa tương thích Customer API: bàn -> chi nhánh -> khu vực -> reservation.
        $stmt = $pdo->prepare('SELECT is_active, opening_time, closing_time FROM branches WHERE id = ? FOR SHARE');
        $stmt->execute([$branchId]);
        $branch = $stmt->fetch();
        if (!$branch || !(bool)$branch['is_active']) throw new ApiException(403, 'FORBIDDEN', 'Chi nhánh không khả dụng.');
        $stmt = $pdo->prepare('SELECT is_active FROM restaurant_areas WHERE id = ? AND branch_id = ? FOR SHARE');
        $stmt->execute([(int)$table['area_id'], $branchId]);
        $area = $stmt->fetch();

        $stmt = $pdo->prepare('SELECT id, table_id, party_size, start_at, end_at, status
                               FROM reservations WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $reservation = $stmt->fetch();
        if (!$reservation) throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy lượt đặt bàn.');
        // Không cho phép thay table_id; nếu có thay đổi ngoài contract, dừng an toàn.
        if ((int)$reservation['table_id'] !== $tableId) throw new ApiException(409, 'INVALID_STATE_TRANSITION', 'Lượt đặt đã thay đổi. Vui lòng tải lại.');

        $allowed = [
            'pending' => ['confirmed', 'cancelled'],
            'confirmed' => ['checked_in', 'cancelled'],
            'checked_in' => ['completed'],
            'completed' => [],
            'cancelled' => [],
        ];
        if (!in_array($target, $allowed[$reservation['status']] ?? [], true)) {
            throw new ApiException(409, 'INVALID_STATE_TRANSITION', 'Không thể chuyển sang trạng thái này.');
        }
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);
        $start = new DateTimeImmutable($reservation['start_at'], $utc);
        $end = new DateTimeImmutable($reservation['end_at'], $utc);
        $newTableStatus = null;

        if ($target === 'confirmed' || $target === 'checked_in') {
            if (!$area || !(bool)$area['is_active'] || $table['physical_status'] === 'out_of_service') {
                throw new ApiException(409, 'TABLE_UNAVAILABLE', 'Bàn hoặc khu vực không khả dụng.');
            }
            // Sức chứa có thể đã thay đổi sau khi khách đặt; đây là conflict với dữ liệu hiện tại.
            $party = (int)$reservation['party_size'];
            if ($party > (int)$table['capacity'] || ($table['area_type'] === 'quiet' && $party > 4)) {
                throw new ApiException(409, 'TABLE_UNAVAILABLE', 'Bàn không còn đủ sức chứa.');
            }
        }
        if ($target === 'confirmed') {
            // Kiểm tra lịch đã lưu; không tính lại end_at theo duration hiện tại.
            // Cho phép xác nhận trong khung đang diễn ra, nhưng không xác nhận lượt đã hết giờ.
            $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
            $day = $start->setTimezone($tz)->format('Y-m-d');
            $opening = new DateTimeImmutable($day . ' ' . $branch['opening_time'], $tz);
            $closing = new DateTimeImmutable($day . ' ' . $branch['closing_time'], $tz);
            if ($end <= $now || $start < $opening || $end > $closing) {
                throw new ApiException(409, 'INVALID_STATE_TRANSITION', 'Khung giờ đặt đã hết hoặc ngoài giờ hoạt động.');
            }
            $near = filter_var(tf_config('TABLE_NEAR_WINDOW_MINUTES', '15'), FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0, 'max_range' => 1440]]);
            if ($near === false) throw new RuntimeException('Invalid TABLE_NEAR_WINDOW_MINUTES');
            if ($start <= $now->modify("+{$near} minutes") && $table['physical_status'] !== 'available') {
                throw new ApiException(409, 'TABLE_UNAVAILABLE', 'Bàn chưa sẵn sàng cho khung giờ này.');
            }
            // Loại chính lượt đang xác nhận khỏi điều kiện chồng lấn.
            $stmt = $pdo->prepare("SELECT id FROM reservations WHERE table_id = ? AND id <> ?
                    AND status IN ('pending','confirmed','checked_in')
                    AND start_at < ? AND end_at > ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$tableId, $id, $reservation['end_at'], $reservation['start_at']]);
            if ($stmt->fetchColumn() !== false) throw new ApiException(409, 'TABLE_ALREADY_BOOKED', 'Bàn có lượt đặt trùng giờ.');
        } elseif ($target === 'checked_in') {
            if ($now < $start || $now >= $end) {
                throw new ApiException(409, 'INVALID_STATE_TRANSITION', 'Chỉ check-in trong khung giờ đặt.');
            }
            if ($table['physical_status'] !== 'available') throw new ApiException(409, 'TABLE_UNAVAILABLE', 'Bàn chưa sẵn sàng.');
            // Kiểm tra khách khác chưa hoàn thành, kể cả khi đã quá giờ dự kiến.
            $stmt = $pdo->prepare("SELECT id FROM reservations WHERE table_id = ? AND id <> ?
                                    AND status = 'checked_in' LIMIT 1 FOR UPDATE");
            $stmt->execute([$tableId, $id]);
            if ($stmt->fetchColumn() !== false) throw new ApiException(409, 'TABLE_UNAVAILABLE', 'Bàn đang phục vụ lượt đặt khác.');
            $newTableStatus = 'occupied';
        } elseif ($target === 'completed') {
            if ($table['physical_status'] !== 'occupied') throw new ApiException(409, 'TABLE_UNAVAILABLE', 'Trạng thái vật lý của bàn không phù hợp.');
            $stmt = $pdo->prepare("SELECT id FROM orders WHERE reservation_id = ? AND table_id = ? AND status = 'open' LIMIT 1 FOR UPDATE");
            $stmt->execute([$id, $tableId]);
            if ($stmt->fetchColumn() !== false) throw new ApiException(409, 'ORDER_STILL_OPEN', 'Cần hoàn thành hoặc hủy các đơn gọi món đang mở.');
            $newTableStatus = 'cleaning';
        }
        // Hủy chỉ đổi reservation, không làm bàn đang phục vụ khách khác thành available.
        $stmt = $pdo->prepare('UPDATE reservations SET status = ?, updated_at = UTC_TIMESTAMP(6) WHERE id = ?');
        $stmt->execute([$target, $id]);
        if ($newTableStatus !== null) {
            $stmt = $pdo->prepare('UPDATE restaurant_tables SET physical_status = ?, updated_at = UTC_TIMESTAMP(6) WHERE id = ?');
            $stmt->execute([$newTableStatus, $tableId]);
        }
        $stmt = $pdo->prepare(staff_reservation_select() . ' WHERE r.id = ? AND t.branch_id = ?');
        $stmt->execute([$id, $branchId]);
        $updated = $stmt->fetch();
        if (!$updated) throw new RuntimeException('Updated reservation not found');
        $result = staff_reservation_json($updated);

        // Ghi event cuối transaction. Không đưa phone, customer_name hoặc note vào payload.
        append_event($pdo, $branchId, 'reservation.updated', $id, ['table_id' => $tableId, 'status' => $target]);
        if ($newTableStatus !== null) {
            append_event($pdo, $branchId, 'table.status_changed', $tableId,
                ['table_id' => $tableId, 'physical_status' => $newTableStatus]);
        }
        return $result; // db_transaction commit trước khi controller trả HTTP 200.
    });
}

api_run(function (): void {
    $method = api_require_method('GET', 'PATCH');
    $user = staff_require_user();
    if ($method === 'PATCH') staff_require_csrf();
    // Không giữ session lock trong lúc chờ khóa DB; auth/CSRF đã được kiểm tra.
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $allowed = $method === 'GET' ? ['branch_id', 'status', 'date', 'table_id'] : ['branch_id', 'id'];
    validate_fields($_GET, $allowed, $method === 'PATCH' ? ['id'] : []);
    $branchId = staff_require_branch($user, $_GET['branch_id'] ?? null);
    if ($method === 'GET') api_success(list_staff_reservations(db(), $branchId, $_GET));

    $id = validate_id($_GET['id']);
    $input = json_body();
    validate_fields($input, ['status'], ['status']);
    $target = validate_enum($input['status'], 'status', staff_reservation_statuses());
    api_success(update_staff_reservation(db(), $branchId, $id, $target));
});
