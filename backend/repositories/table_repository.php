<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';


/**
 * Retrieve public tables belonging to an active branch.
 */
function get_customer_tables(
    int $branchId,
    ?int $areaId = null,
    ?DateTimeImmutable $startAt = null
): array {

    $pdo = db();

    $utc = new DateTimeZone('UTC');

    $now = new DateTimeImmutable('now', $utc);

    $startAt = ($startAt ?? $now)->setTimezone($utc);

    $endAt = $startAt->modify('+90 minutes');


    // 1. Validate the branch.
    $stmt = $pdo->prepare("
        SELECT id, is_active
        FROM branches
        WHERE id = :branch_id
    ");

    $stmt->execute([
        'branch_id' => $branchId
    ]);

    $branch = $stmt->fetch(PDO::FETCH_ASSOC);


    if (!$branch) {

        throw new ApiException(
            404,
            'NOT_FOUND',
            'Không tìm thấy chi nhánh.'
        );

    }


    if (!(bool) $branch['is_active']) {

        throw new ApiException(
            409,
            'BRANCH_UNAVAILABLE',
            'Chi nhánh hiện không hoạt động.'
        );

    }


    // 2. Validate the selected area.
    if ($areaId !== null) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM restaurant_areas
            WHERE id = :area_id
              AND branch_id = :branch_id
              AND is_active = 1
        ");

        $stmt->execute([
            'area_id' => $areaId,
            'branch_id' => $branchId
        ]);


        if (!$stmt->fetch()) {

            throw new ApiException(
                422,
                'VALIDATION_ERROR',
                'Khu vực không hợp lệ.',
                [
                    'area_id' =>
                        'Khu vực không thuộc chi nhánh hoặc không hoạt động.'
                ]
            );

        }

    }


    // 3. Retrieve table information and overlapping reservations.
    $sql = "
        SELECT
            t.id,
            t.branch_id,
            t.area_id,
            a.name AS area_name,
            t.area_type,
            t.table_number,
            t.capacity,
            t.physical_status,
            t.position_x,
            t.position_y,

            CASE
                WHEN t.area_type = 'vip'
                THEN 5
                ELSE 0
            END AS vip_rate,

            EXISTS (
                SELECT 1
                FROM reservations AS r

                WHERE r.table_id = t.id

                  AND r.status IN (
                      'pending',
                      'confirmed',
                      'checked_in'
                  )

                  AND r.start_at < :end_at
                  AND r.end_at > :start_at

            ) AS has_reservation

        FROM restaurant_tables AS t

        INNER JOIN restaurant_areas AS a
            ON a.id = t.area_id
            AND a.branch_id = t.branch_id

        WHERE t.branch_id = :branch_id
          AND a.is_active = 1
    ";


    $params = [

        'branch_id' => $branchId,

        'start_at' =>
            $startAt->format('Y-m-d H:i:s.u'),

        'end_at' =>
            $endAt->format('Y-m-d H:i:s.u')

    ];


    // 4. Apply the optional area filter.
    if ($areaId !== null) {

        $sql .= " AND t.area_id = :area_id";

        $params['area_id'] = $areaId;

    }


    $sql .= " ORDER BY t.table_number ASC";


    // 5. Execute the SQL query.
    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $tables = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // 6. Normalize data types and calculate display status.
    foreach ($tables as &$table) {

        $table['id'] = (int) $table['id'];

        $table['branch_id'] =
            (int) $table['branch_id'];

        $table['area_id'] =
            (int) $table['area_id'];

        $table['capacity'] =
            (int) $table['capacity'];

        $table['position_x'] =
            (float) $table['position_x'];

        $table['position_y'] =
            (float) $table['position_y'];

        $table['vip_rate'] =
            (int) $table['vip_rate'];


        $table['display_status'] =
            calculate_customer_table_status(
                $table['physical_status'],
                (bool) $table['has_reservation'],
                $startAt,
                $now
            );


        // Remove internal query fields.
        unset($table['has_reservation']);

    }


    unset($table);

    return $tables;

}


/**
 * Calculate public table status for a viewing period.
 */
function calculate_customer_table_status(
    string $physicalStatus,
    bool $hasReservation,
    DateTimeImmutable $startAt,
    DateTimeImmutable $now
): string {

    // Out-of-service tables are always unavailable.
    if ($physicalStatus === 'out_of_service') {

        return 'out_of_service';

    }


    // Check physical status for the near future.
    $nearFuture = $now->modify('+15 minutes');


    if (
        $startAt <= $nearFuture &&
        in_array(
            $physicalStatus,
            ['occupied', 'cleaning'],
            true
        )
    ) {

        return $physicalStatus;

    }


    // Check overlapping reservations.
    if ($hasReservation) {

        return 'reserved';

    }


    // Otherwise, the table is expected to be available.
    return 'available';

}
