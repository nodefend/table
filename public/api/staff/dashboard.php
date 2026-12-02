<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../backend/middleware/staff_auth.php';

api_run(function (): void {
    api_require_method('GET');
    $user = staff_require_user();
    session_write_close();
    validate_fields($_GET, ['branch_id', 'date']);
    $branchId = staff_require_branch($user, $_GET['branch_id'] ?? null);

    $localZone = new DateTimeZone('Asia/Ho_Chi_Minh');
    $utc = new DateTimeZone('UTC');
    $date = isset($_GET['date'])
        ? validate_date($_GET['date'])
        : (new DateTimeImmutable('now', $localZone))->format('Y-m-d');
    $localStart = new DateTimeImmutable($date . ' 00:00:00', $localZone);
    $startUtc = $localStart->setTimezone($utc)->format('Y-m-d H:i:s');
    $endUtc = $localStart->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');

    // Mỗi nhóm đếm độc lập để lượt đặt và đơn món không nhân số bàn.
    // Một câu SQL lấy cùng snapshot cho cả ba nhóm số liệu.
    $query = db()->prepare(<<<'SQL'
        WITH table_totals AS (
            SELECT COUNT(CASE WHEN physical_status = 'available' THEN 1 END) AS available,
                   COUNT(CASE WHEN physical_status = 'occupied' THEN 1 END) AS occupied,
                   COUNT(CASE WHEN physical_status = 'cleaning' THEN 1 END) AS cleaning,
                   COUNT(CASE WHEN physical_status = 'out_of_service' THEN 1 END) AS out_of_service
            FROM restaurant_tables
            WHERE branch_id = ?
        ),
        reservation_totals AS (
            SELECT COUNT(CASE WHEN r.status = 'pending' THEN 1 END) AS pending,
                   COUNT(CASE WHEN r.status = 'confirmed' THEN 1 END) AS confirmed,
                   COUNT(CASE WHEN r.status = 'checked_in' THEN 1 END) AS checked_in,
                   COUNT(CASE WHEN r.status = 'completed' THEN 1 END) AS completed,
                   COUNT(CASE WHEN r.status = 'cancelled' THEN 1 END) AS cancelled
            FROM reservations AS r
            JOIN restaurant_tables AS t ON t.id = r.table_id
            WHERE t.branch_id = ? AND r.start_at >= ? AND r.start_at < ?
        ),
        order_totals AS (
            SELECT COUNT(*) AS open_order_count
            FROM orders AS o
            JOIN restaurant_tables AS t ON t.id = o.table_id
            WHERE t.branch_id = ? AND o.status = 'open'
        )
        SELECT table_totals.*, reservation_totals.*, order_totals.open_order_count
        FROM table_totals CROSS JOIN reservation_totals CROSS JOIN order_totals
        SQL);
    $query->execute([$branchId, $branchId, $startUtc, $endUtc, $branchId]);
    $totals = $query->fetch();

    api_success([
        'branch_id' => $branchId,
        'date' => $date,
        'table_counts' => [
            'available' => (int)$totals['available'],
            'occupied' => (int)$totals['occupied'],
            'cleaning' => (int)$totals['cleaning'],
            'out_of_service' => (int)$totals['out_of_service'],
        ],
        'reservation_counts' => [
            'pending' => (int)$totals['pending'],
            'confirmed' => (int)$totals['confirmed'],
            'checked_in' => (int)$totals['checked_in'],
            'completed' => (int)$totals['completed'],
            'cancelled' => (int)$totals['cancelled'],
        ],
        'open_order_count' => (int)$totals['open_order_count'],
    ]);
});
