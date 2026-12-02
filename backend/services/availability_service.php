<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../repositories/table_repository.php';


/**
 * Retrieve branch information for availability checking.
 */
function get_availability_branch(int $branchId): array
{
    $pdo = db();

    $stmt = $pdo->prepare("
        SELECT
            id,
            branch_code,
            name,
            city,
            opening_time,
            closing_time,
            is_active
        FROM branches
        WHERE id = :branch_id
    ");

    $stmt->execute([
        'branch_id' => $branchId
    ]);

    $branch = $stmt->fetch(PDO::FETCH_ASSOC);


    // Validate branch existence.

    if (!$branch) {

        throw new ApiException(
            404,
            'NOT_FOUND',
            'Không tìm thấy chi nhánh.'
        );

    }


    // Validate branch activity.

    if (!(bool) $branch['is_active']) {

        throw new ApiException(
            409,
            'BRANCH_UNAVAILABLE',
            'Chi nhánh hiện không hoạt động.'
        );

    }

    return $branch;
}


/**
 * Determine whether a table is suitable
 * for the requested number of guests.
 */
function is_table_suitable(
    array $table,
    int $partySize
): bool {

    // Reject tables that are not available.

    if ($table['display_status'] !== 'available') {

        return false;

    }


    // Reject tables with insufficient capacity.

    if ((int) $table['capacity'] < $partySize) {

        return false;

    }


    // Quiet areas support a maximum of four guests.

    if (
        $table['area_type'] === 'quiet' &&
        $partySize > 4
    ) {

        return false;

    }


    return true;
}


/**
 * Find available tables for a requested
 * branch, time, party size and optional area.
 *
 * The result is a snapshot, not a reservation.
 */
function find_available_tables(
    int $branchId,
    DateTimeImmutable $startAt,
    int $partySize,
    ?int $areaId = null
): array {

    // 1. Validate the party size.

    validate_party_size($partySize);


    // 2. Normalize the requested datetime to UTC.

    $utc = new DateTimeZone('UTC');

    $startAt = $startAt->setTimezone($utc);

    $now = new DateTimeImmutable(
        'now',
        $utc
    );


    // 3. Validate the branch.

    $branch = get_availability_branch(
        $branchId
    );


    // 4. Validate the booking window.
    //
    // The existing helper checks:
    // - The requested start time is not in the past.
    // - The reservation lasts 90 minutes.
    // - The complete booking window is within
    //   the branch's local opening hours.

    validate_booking_window(
        $startAt,
        $branch['opening_time'],
        $branch['closing_time'],
        $now
    );


    // 5. Retrieve tables using the existing repository.
    //
    // The repository already checks:
    // - Branch and area validity.
    // - Active restaurant areas.
    // - Out-of-service tables.
    // - Occupied and cleaning tables.
    // - Overlapping reservations.
    // - Display status at the requested time.

    $tables = get_customer_tables(
        $branchId,
        $areaId,
        $startAt
    );


    // 6. Filter suitable tables.

    $availableTables = array_filter(
        $tables,

        static function (array $table) use ($partySize): bool {

            return is_table_suitable(
                $table,
                $partySize
            );

        }
    );


    // 7. Reindex the filtered array.
    //
    // Ensure that JSON returns an array,
    // including [] when no tables are available.

    return array_values(
        $availableTables
    );

}
