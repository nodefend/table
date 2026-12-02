<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../config/database.php';

require_once __DIR__ .
    '/../helpers/response.php';

require_once __DIR__ .
    '/../helpers/validation.php';

/**
 * Convert database UTC timestamps to ISO 8601.
 */
function lookup_format_utc(string $value): string
{
    return (new DateTimeImmutable(
        $value,
        new DateTimeZone('UTC')
    ))->setTimezone(
        new DateTimeZone('UTC')
    )->format('Y-m-d\TH:i:s.u\Z');
}

/**
 * Validate lookup credentials.
 */
function validate_reservation_lookup(
    array $input
): array {

    validate_fields(
        $input,
        ['reservation_code', 'phone'],
        ['reservation_code', 'phone']
    );

    $reservationCode = validate_text(
        $input['reservation_code'],
        'reservation_code',
        40
    );

    $phone = validate_phone(
        $input['phone']
    );

    return [
        'reservation_code' => $reservationCode,
        'phone' => $phone
    ];
}

/**
 * Retrieve a reservation only when both credentials match.
 *
 * Return ReservationPublic without private phone or
 * internal reservation identifiers.
 */
function lookup_customer_reservation(
    array $input
): array {

    $data = validate_reservation_lookup(
        $input
    );

    $pdo = db();

    $sql = "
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

        WHERE r.reservation_code = :reservation_code

          AND BINARY r.phone = :phone

        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'reservation_code' =>
            $data['reservation_code'],

        'phone' =>
            $data['phone']
    ]);

    $reservation = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    // Use the same error when either credential is wrong.
    if (!$reservation) {

        throw new ApiException(
            404,
            'NOT_FOUND',
            'Không tìm thấy thông tin đặt bàn phù hợp.'
        );
    }

    return [
        'reservation_code' =>
            $reservation['reservation_code'],

        'branch_id' =>
            (int) $reservation['branch_id'],

        'branch_name' =>
            $reservation['branch_name'],

        'city' =>
            $reservation['city'],

        'table_id' =>
            (int) $reservation['table_id'],

        'table_number' =>
            $reservation['table_number'],

        'area_type' =>
            $reservation['area_type'],

        'area_name' =>
            $reservation['area_name'],

        'party_size' =>
            (int) $reservation['party_size'],

        'start_at' =>
            lookup_format_utc(
                $reservation['start_at']
            ),

        'end_at' =>
            lookup_format_utc(
                $reservation['end_at']
            ),

        'status' =>
            $reservation['status'],

        'customer_name' =>
            $reservation['customer_name'],

        'note' =>
            $reservation['note']
    ];
}
