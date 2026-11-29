<?php
declare(strict_types=1);

// Staff API: GET sơ đồ bàn, PATCH trạng thái vật lý.
$backend = dirname(__DIR__, 3) . '/backend';
require_once $backend . '/config/database.php';
require_once $backend . '/middleware/staff_auth.php';
require_once $backend . '/helpers/events.php';

/** Snapshot giống Customer API, nhưng Staff được xem cả khu vực inactive. */
function staff_table_snapshot(PDO $pdo, int $branchId, ?int $areaId, DateTimeImmutable $start,
    DateTimeImmutable $now, ?int $tableId = null): array
{
    $duration = filter_var(tf_config('RESERVATION_DURATION_MINUTES', '90'), FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 1440]]);
    $nearMinutes = filter_var(tf_config('TABLE_NEAR_WINDOW_MINUTES', '15'), FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 1440]]);
    if ($duration === false || $nearMinutes === false) throw new RuntimeException('Invalid table time configuration');
    $end = $start->modify("+{$duration} minutes");
    $near = $start <= $now->modify("+{$nearMinutes} minutes");
    $sql = "SELECT t.id, t.branch_id, t.area_id, a.name AS area_name, t.area_type,
                   t.table_number, t.capacity, t.physical_status, t.position_x, t.position_y,
                   CASE
                       WHEN t.physical_status = 'out_of_service' THEN 'out_of_service'
                       WHEN ? = 1 AND t.physical_status IN ('occupied','cleaning') THEN t.physical_status
                       WHEN EXISTS (SELECT 1 FROM reservations r
                           WHERE r.table_id = t.id AND r.status IN ('pending','confirmed','checked_in')
                             AND r.start_at < ? AND r.end_at > ?) THEN 'reserved'
                       ELSE 'available'
                   END AS display_status,
                   CASE WHEN t.area_type = 'vip' THEN 5 ELSE 0 END AS vip_rate
            FROM restaurant_tables t
            JOIN restaurant_areas a ON a.id = t.area_id AND a.branch_id = t.branch_id
            JOIN branches b ON b.id = t.branch_id
            WHERE t.branch_id = ? AND b.is_active = 1";
    $params = [$near ? 1 : 0, $end->format('Y-m-d H:i:s.u'), $start->format('Y-m-d H:i:s.u'), $branchId];
    if ($areaId !== null) {
        $sql .= ' AND t.area_id = ?';
        $params[] = $areaId;
    }
    if ($tableId !== null) {
        $sql .= ' AND t.id = ?';
        $params[] = $tableId;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY t.table_number, t.id');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        foreach (['id', 'branch_id', 'area_id', 'capacity', 'vip_rate'] as $key) {
            $row[$key] = (int)$row[$key];
        }
        $row['position_x'] = (float)$row['position_x'];
        $row['position_y'] = (float)$row['position_y'];
    }
    unset($row);
    return $rows;
}

function list_staff_tables(PDO $pdo, int $branchId, ?int $areaId, DateTimeImmutable $start, DateTimeImmutable $now): array
{
    if ($areaId !== null) {
        $stmt = $pdo->prepare('SELECT branch_id FROM restaurant_areas WHERE id = ?');
        $stmt->execute([$areaId]);
        $scope = $stmt->fetchColumn();
        if ($scope === false) throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy khu vực.');
        if ((int)$scope !== $branchId) throw new ApiException(403, 'FORBIDDEN', 'Khu vực không thuộc chi nhánh được phép.');
    }
    return staff_table_snapshot($pdo, $branchId, $areaId, $start, $now);
}

function update_staff_table(PDO $pdo, int $branchId, int $id, string $target): array
{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    return db_transaction($pdo, function (PDO $pdo) use ($branchId, $id, $target): array {
        // Khóa cùng hàng mà Customer API khóa trước khi đặt bàn.
        $stmt = $pdo->prepare('SELECT id, branch_id, physical_status FROM restaurant_tables WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $table = $stmt->fetch();
        if (!$table) throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy bàn.');
        if ((int)$table['branch_id'] !== $branchId) throw new ApiException(403, 'FORBIDDEN', 'Bàn không thuộc chi nhánh được phép.');
        $stmt = $pdo->prepare('SELECT is_active FROM branches WHERE id = ? FOR SHARE');
        $stmt->execute([$branchId]);
        $branch = $stmt->fetch();
        if (!$branch || !(bool)$branch['is_active']) throw new ApiException(403, 'FORBIDDEN', 'Chi nhánh không khả dụng.');

        // occupied và cleaning được tạo bởi check-in/complete trong reservations.php.
        // PATCH trực tiếp không được bỏ qua nghiệp vụ đó.
        $allowed = [
            'available' => ['out_of_service'],
            'occupied' => [],
            'cleaning' => ['available'],
            'out_of_service' => ['available'],
        ];
        if (!in_array($target, $allowed[$table['physical_status']] ?? [], true)) {
            throw new ApiException(409, 'INVALID_STATE_TRANSITION', 'Không thể chuyển trực tiếp sang trạng thái bàn này.');
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($target === 'out_of_service') {
            // Không ngừng phục vụ bàn còn lịch đặt đang có hiệu lực và chưa kết thúc.
            $stmt = $pdo->prepare("SELECT id FROM reservations WHERE table_id = ?
                     AND status IN ('pending','confirmed','checked_in') AND end_at > ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$id, $now->format('Y-m-d H:i:s.u')]);
            if ($stmt->fetchColumn() !== false) throw new ApiException(409, 'TABLE_HAS_ACTIVE_RESERVATIONS', 'Bàn còn lượt đặt chưa kết thúc.');
        }
        $stmt = $pdo->prepare('UPDATE restaurant_tables SET physical_status = ?, updated_at = UTC_TIMESTAMP(6) WHERE id = ?');
        $stmt->execute([$target, $id]);
        // PATCH trả Table ở thời điểm hiện tại; có thể display_status=reserved dù physical_status=available.
        $rows = staff_table_snapshot($pdo, $branchId, null, $now, $now, $id);
        if (!$rows) throw new RuntimeException('Updated table not found');
        append_event($pdo, $branchId, 'table.status_changed', $id,
            ['table_id' => $id, 'physical_status' => $target]);
        return $rows[0];
    });
}

api_run(function (): void {
    $method = api_require_method('GET', 'PATCH');
    $user = staff_require_user();
    if ($method === 'PATCH') staff_require_csrf();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $allowed = $method === 'GET' ? ['branch_id', 'area_id', 'start_at'] : ['branch_id', 'id'];
    validate_fields($_GET, $allowed, $method === 'PATCH' ? ['id'] : []);
    $branchId = staff_require_branch($user, $_GET['branch_id'] ?? null);
    if ($method === 'GET') {
        $areaId = isset($_GET['area_id']) ? validate_id($_GET['area_id'], 'area_id') : null;
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $start = isset($_GET['start_at']) ? validate_datetime($_GET['start_at']) : $now;
        api_success(list_staff_tables(db(), $branchId, $areaId, $start, $now));
    }
    $id = validate_id($_GET['id']);
    $input = json_body();
    validate_fields($input, ['physical_status'], ['physical_status']);
    $target = validate_enum($input['physical_status'], 'physical_status', ['available', 'occupied', 'cleaning', 'out_of_service']);
    api_success(update_staff_table(db(), $branchId, $id, $target));
});
