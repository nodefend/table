<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';


/* ==========================================================
   01. RESERVATION DURATION CONFIGURATION
   ========================================================== */

/**
 * Read the configured reservation duration.
 *
 * Default: 90 minutes.
 */
function customer_reservation_duration_minutes(): int
{
    $duration = filter_var(

        tf_config(
            'RESERVATION_DURATION_MINUTES',
            '90'
        ),

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1,
                'max_range' => 1440
            ]
        ]

    );


    // Reject invalid configuration values.

    if ($duration === false) {

        throw new RuntimeException(
            'Invalid reservation duration configuration.'
        );

    }


    return $duration;

}


/* ==========================================================
   02. TABLE STATUS BUFFER CONFIGURATION
   ========================================================== */

/**
 * Read the configured physical table status buffer.
 *
 * Default: 15 minutes.
 *
 * Occupied and cleaning tables cannot accept
 * reservations starting within this period.
 */
function customer_table_status_buffer_minutes(): int
{
    $buffer = filter_var(

        tf_config(
            'IMMEDIATE_BOOKING_WINDOW_MINUTES',
            '15'
        ),

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 0,
                'max_range' => 1440
            ]
        ]

    );


    // Reject invalid configuration values.

    if ($buffer === false) {

        throw new RuntimeException(
            'Invalid table status buffer configuration.'
        );

    }


    return $buffer;

}


/* ==========================================================
   03. GET CUSTOMER TABLES
   ========================================================== */

/**
 * Retrieve public tables belonging to an active branch.
 *
 * The result includes physical table status and
 * display status for the requested booking interval.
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


    // Read the configured reservation duration.

    $duration = customer_reservation_duration_minutes();


    // Calculate the reservation end time.

    $endAt = $startAt->modify(
        "+{$duration} minutes"
    );


    /* ------------------------------------------------------
       STEP 1. VALIDATE THE BRANCH
       ------------------------------------------------------ */

    $stmt = $pdo->prepare("
        SELECT
            id,
            is_active

        FROM branches

        WHERE id = :branch_id
    ");


    $stmt->execute([

        'branch_id' => $branchId

    ]);


    $branch = $stmt->fetch(PDO::FETCH_ASSOC);


    // Reject nonexistent branches.

    if (!$branch) {

        throw new ApiException(

            404,

            'NOT_FOUND',

            'Không tìm thấy chi nhánh.'

        );

    }


    // Reject inactive branches.

    if (!(bool) $branch['is_active']) {

        throw new ApiException(

            409,

            'BRANCH_UNAVAILABLE',

            'Chi nhánh hiện không hoạt động.'

        );

    }


    /* ------------------------------------------------------
       STEP 2. VALIDATE THE SELECTED AREA
       ------------------------------------------------------ */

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


        // Reject invalid or inactive areas.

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


    /* ------------------------------------------------------
       STEP 3. RETRIEVE TABLE INFORMATION
       AND OVERLAPPING RESERVATIONS
       ------------------------------------------------------ */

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


    // Prepare query parameters.

    $params = [

        'branch_id' => $branchId,

        'start_at' =>
            $startAt->format('Y-m-d H:i:s.u'),

        'end_at' =>
            $endAt->format('Y-m-d H:i:s.u')

    ];


    /* ------------------------------------------------------
       STEP 4. APPLY THE OPTIONAL AREA FILTER
       ------------------------------------------------------ */

    if ($areaId !== null) {

        $sql .= " AND t.area_id = :area_id";

        $params['area_id'] = $areaId;

    }


    // Sort tables by table number.

    $sql .= " ORDER BY t.table_number ASC";


    /* ------------------------------------------------------
       STEP 5. EXECUTE THE SQL QUERY
       ------------------------------------------------------ */

    $stmt = $pdo->prepare($sql);


    $stmt->execute($params);


    $tables = $stmt->fetchAll(PDO::FETCH_ASSOC);


    /* ------------------------------------------------------
       STEP 6. NORMALIZE RESPONSE DATA
       AND CALCULATE DISPLAY STATUS
       ------------------------------------------------------ */

    foreach ($tables as &$table) {


        // Normalize table ID.

        $table['id'] =
            (int) $table['id'];


        // Normalize branch ID.

        $table['branch_id'] =
            (int) $table['branch_id'];


        // Normalize area ID.

        $table['area_id'] =
            (int) $table['area_id'];


        // Normalize seating capacity.

        $table['capacity'] =
            (int) $table['capacity'];


        // Normalize table position coordinates.

        $table['position_x'] =
            (float) $table['position_x'];

        $table['position_y'] =
            (float) $table['position_y'];


        // Normalize VIP surcharge rate.

        $table['vip_rate'] =
            (int) $table['vip_rate'];


        // Calculate public display status.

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


    // Remove the reference to the final array element.

    unset($table);


    // Return the public table list.

    return $tables;

}


/* ==========================================================
   04. CALCULATE CUSTOMER TABLE DISPLAY STATUS
   ========================================================== */

/**
 * Calculate public table status for a viewing period.
 *
 * Status priority:
 *
 * 1. Out of service
 * 2. Occupied or cleaning within the configured buffer
 * 3. Overlapping active reservation
 * 4. Available
 */
function calculate_customer_table_status(
    string $physicalStatus,
    bool $hasReservation,
    DateTimeImmutable $startAt,
    DateTimeImmutable $now
): string {


    /* ------------------------------------------------------
       STEP 1. CHECK OUT-OF-SERVICE STATUS
       ------------------------------------------------------ */

    // Out-of-service tables are always unavailable.

    if ($physicalStatus === 'out_of_service') {

        return 'out_of_service';

    }


    /* ------------------------------------------------------
       STEP 2. CHECK PHYSICAL STATUS
       FOR THE NEAR FUTURE
       ------------------------------------------------------ */

    // Read the configured table status buffer.

    $buffer = customer_table_status_buffer_minutes();


    // Calculate the near-future threshold.

    $nearFuture = $now->modify(
        "+{$buffer} minutes"
    );


    // Occupied and cleaning tables are unavailable
    // when the requested start time is within
    // the configured buffer.

    if (

        $startAt <= $nearFuture &&

        in_array(

            $physicalStatus,

            [
                'occupied',
                'cleaning'
            ],

            true

        )

    ) {

        return $physicalStatus;

    }


    /* ------------------------------------------------------
       STEP 3. CHECK OVERLAPPING RESERVATIONS
       ------------------------------------------------------ */

    // Existing active reservations block
    // the requested booking interval.

    if ($hasReservation) {

        return 'reserved';

    }


    /* ------------------------------------------------------
       STEP 4. RETURN AVAILABLE STATUS
       ------------------------------------------------------ */

    // No blocking physical status or reservation
    // was found for the requested booking interval.

    return 'available';

}
