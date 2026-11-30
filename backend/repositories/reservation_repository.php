<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';


/* ==========================================================
   01. LOCK RESTAURANT TABLE
   ========================================================== */

/**
 * Lock the selected restaurant table.
 *
 * The table lock must be acquired before checking
 * reservation overlaps or inserting a reservation.
 *
 * This function must be called inside a transaction.
 */
function lock_reservation_table(
    PDO $pdo,
    int $tableId
): ?array {

    // Ensure that the table lock belongs to a transaction.

    if (!$pdo->inTransaction()) {

        throw new LogicException(
            'Table locking requires an active transaction.'
        );

    }


    // Lock the selected restaurant table.

    $stmt = $pdo->prepare("
        SELECT
            id,
            branch_id,
            area_id,
            area_type,
            table_number,
            capacity,
            physical_status

        FROM restaurant_tables

        WHERE id = :table_id

        FOR UPDATE
    ");


    $stmt->execute([

        'table_id' => $tableId

    ]);


    $table = $stmt->fetch(PDO::FETCH_ASSOC);


    // Return null when the requested table does not exist.

    if (!$table) {

        return null;

    }


    // Normalize numeric fields.

    $table['id'] =
        (int) $table['id'];

    $table['branch_id'] =
        (int) $table['branch_id'];

    $table['area_id'] =
        (int) $table['area_id'];

    $table['capacity'] =
        (int) $table['capacity'];


    return $table;

}


/* ==========================================================
   02. GET RESERVATION BOOKING CONTEXT
   ========================================================== */

/**
 * Retrieve the current booking context, including
 * table, branch and restaurant area information.
 *
 * The selected table must already be locked.
 */
function get_reservation_booking_context(
    PDO $pdo,
    int $tableId
): ?array {

    if (!$pdo->inTransaction()) {

        throw new LogicException(
            'Booking context requires an active transaction.'
        );

    }


    // Retrieve the current database values.

    $stmt = $pdo->prepare("
        SELECT
            t.id AS table_id,

            t.branch_id,
            t.area_id,
            t.area_type,
            t.table_number,
            t.capacity,
            t.physical_status,

            b.name AS branch_name,
            b.city,
            b.opening_time,
            b.closing_time,
            b.is_active AS branch_is_active,

            a.name AS area_name,
            a.is_active AS area_is_active,

            CASE
                WHEN t.area_type = 'vip'
                THEN 5
                ELSE 0
            END AS vip_rate

        FROM restaurant_tables AS t

        INNER JOIN branches AS b
            ON b.id = t.branch_id

        INNER JOIN restaurant_areas AS a
            ON a.id = t.area_id
            AND a.branch_id = t.branch_id
            AND a.area_type = t.area_type

        WHERE t.id = :table_id

        FOR UPDATE
    ");


    $stmt->execute([

        'table_id' => $tableId

    ]);


    $context = $stmt->fetch(PDO::FETCH_ASSOC);


    if (!$context) {

        return null;

    }


    // Normalize numeric values.

    $context['table_id'] =
        (int) $context['table_id'];

    $context['branch_id'] =
        (int) $context['branch_id'];

    $context['area_id'] =
        (int) $context['area_id'];

    $context['capacity'] =
        (int) $context['capacity'];

    $context['vip_rate'] =
        (int) $context['vip_rate'];


    // Normalize boolean values.

    $context['branch_is_active'] =
        (bool) $context['branch_is_active'];

    $context['area_is_active'] =
        (bool) $context['area_is_active'];


    return $context;

}


/* ==========================================================
   03. CHECK RESERVATION OVERLAP
   ========================================================== */

/**
 * Determine whether the selected table has
 * an overlapping active reservation.
 *
 * Blocking reservation statuses:
 * - pending
 * - confirmed
 * - checked_in
 *
 * Adjacent booking intervals are allowed.
 */
function has_reservation_overlap(
    PDO $pdo,
    int $tableId,
    DateTimeImmutable $startAt,
    DateTimeImmutable $endAt
): bool {

    // The table must be locked before calling this function.

    if (!$pdo->inTransaction()) {

        throw new LogicException(
            'Overlap checking requires an active transaction.'
        );

    }


    // Normalize timestamps to UTC.

    $utc = new DateTimeZone('UTC');

    $startAt = $startAt->setTimezone($utc);

    $endAt = $endAt->setTimezone($utc);


    // Protect against invalid internal booking intervals.

    if ($endAt <= $startAt) {

        throw new InvalidArgumentException(
            'Reservation end time must be after start time.'
        );

    }


    // Use a locking read to retrieve current reservation data.

    $stmt = $pdo->prepare("
        SELECT id

        FROM reservations

        WHERE table_id = :table_id

          AND status IN (
              'pending',
              'confirmed',
              'checked_in'
          )

          AND start_at < :end_at

          AND end_at > :start_at

        LIMIT 1

        FOR UPDATE
    ");


    $stmt->execute([

        'table_id' => $tableId,

        'start_at' =>
            $startAt->format('Y-m-d H:i:s.u'),

        'end_at' =>
            $endAt->format('Y-m-d H:i:s.u')

    ]);


    return $stmt->fetchColumn() !== false;

}


/* ==========================================================
   04. INSERT RESERVATION
   ========================================================== */

/**
 * Insert a new reservation with pending status.
 *
 * Input data must already be validated by
 * the Reservation Service.
 *
 * This function does not commit the transaction.
 */
function insert_reservation(
    PDO $pdo,
    string $reservationCode,
    int $tableId,
    string $customerName,
    string $phone,
    int $partySize,
    DateTimeImmutable $startAt,
    DateTimeImmutable $endAt,
    ?string $note = null
): int {

    if (!$pdo->inTransaction()) {

        throw new LogicException(
            'Reservation insertion requires an active transaction.'
        );

    }


    // Normalize timestamps to UTC.

    $utc = new DateTimeZone('UTC');

    $startAt = $startAt->setTimezone($utc);

    $endAt = $endAt->setTimezone($utc);


    // Insert the reservation.

    $stmt = $pdo->prepare("
        INSERT INTO reservations (

            reservation_code,
            table_id,
            customer_name,
            phone,
            party_size,
            start_at,
            end_at,
            status,
            note,
            created_at,
            updated_at

        ) VALUES (

            :reservation_code,
            :table_id,
            :customer_name,
            :phone,
            :party_size,
            :start_at,
            :end_at,
            'pending',
            :note,
            UTC_TIMESTAMP(6),
            UTC_TIMESTAMP(6)

        )
    ");


    $stmt->execute([

        'reservation_code' => $reservationCode,

        'table_id' => $tableId,

        'customer_name' => $customerName,

        'phone' => $phone,

        'party_size' => $partySize,

        'start_at' =>
            $startAt->format('Y-m-d H:i:s.u'),

        'end_at' =>
            $endAt->format('Y-m-d H:i:s.u'),

        'note' => $note

    ]);


    // Retrieve the generated reservation ID.

    $reservationId = filter_var(

        $pdo->lastInsertId(),

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1,
                'max_range' => 9007199254740991
            ]
        ]

    );


    if ($reservationId === false) {

        throw new RuntimeException(
            'Invalid reservation ID after insertion.'
        );

    }


    return $reservationId;

}


/* ==========================================================
   05. GET RESERVATION PUBLIC INFORMATION
   ========================================================== */

/**
 * Retrieve a reservation using the ReservationPublic
 * response format defined in API_CONTRACT.md.
 *
 * Internal repository function.
 *
 * It must only be exposed through an authorized
 * creation or lookup workflow.
 *
 * Customer phone and internal reservation ID
 * must not be returned.
 */
function get_reservation_public_by_id(
    PDO $pdo,
    int $reservationId
): ?array {

    // Retrieve only public reservation fields.

    $stmt = $pdo->prepare("
        SELECT
            r.reservation_code,

            b.id AS branch_id,
            b.name AS branch_name,
            b.city,

            t.id AS table_id,
            t.table_number,
            t.area_type,

            a.name AS area_name,

            r.party_size,
            r.start_at,
            r.end_at,
            r.status,
            r.customer_name,
            r.note

        FROM reservations AS r

        INNER JOIN restaurant_tables AS t
            ON t.id = r.table_id

        INNER JOIN branches AS b
            ON b.id = t.branch_id

        INNER JOIN restaurant_areas AS a
            ON a.id = t.area_id
            AND a.branch_id = t.branch_id
            AND a.area_type = t.area_type

        WHERE r.id = :reservation_id
    ");


    $stmt->execute([

        'reservation_id' => $reservationId

    ]);


    $reservation = $stmt->fetch(PDO::FETCH_ASSOC);


    if (!$reservation) {

        return null;

    }


    // Normalize numeric fields.

    $reservation['branch_id'] =
        (int) $reservation['branch_id'];

    $reservation['table_id'] =
        (int) $reservation['table_id'];

    $reservation['party_size'] =
        (int) $reservation['party_size'];


    // Convert database timestamps to ISO 8601 UTC.

    $utc = new DateTimeZone('UTC');


    $reservation['start_at'] = (

        new DateTimeImmutable(
            $reservation['start_at'],
            $utc
        )

    )->format('Y-m-d\TH:i:s.u\Z');


    $reservation['end_at'] = (

        new DateTimeImmutable(
            $reservation['end_at'],
            $utc
        )

    )->format('Y-m-d\TH:i:s.u\Z');


    return $reservation;

}
