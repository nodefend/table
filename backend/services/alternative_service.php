<?php

declare(strict_types=1);

require_once __DIR__ . '/availability_service.php';

/**
 * Count suitable tables using existing availability rules.
 */
function alternative_available_count(
    int $branchId,
    DateTimeImmutable $startAt,
    int $partySize,
    ?string $areaType = null
): int {
    $tables = get_customer_tables(
        $branchId,
        null,
        $startAt
    );

    $count = 0;

    foreach ($tables as $table) {

        if ($areaType !== null &&
            $table['area_type'] !== $areaType) {
            continue;
        }

        if (is_table_suitable($table, $partySize)) {
            $count++;
        }
    }

    return $count;
}


/**
 * Build the public Alternative response.
 */
function build_alternative(
    array $branch,
    DateTimeImmutable $startAt,
    DateTimeImmutable $endAt,
    int $count
): array {
    $utc = new DateTimeZone('UTC');

    return [
        'branch_id' => (int) $branch['id'],

        'branch_name' => $branch['name'],

        'city' => $branch['city'],

        'start_at' => $startAt
            ->setTimezone($utc)
            ->format('Y-m-d\TH:i:s.u\Z'),

        'end_at' => $endAt
            ->setTimezone($utc)
            ->format('Y-m-d\TH:i:s.u\Z'),

        'available_count' => $count
    ];
}


/**
 * Check whether an alternative booking window is valid.
 */
function alternative_booking_end(
    array $branch,
    DateTimeImmutable $startAt,
    DateTimeImmutable $now
): ?DateTimeImmutable {

    try {

        return validate_booking_window(
            $startAt,
            $branch['opening_time'],
            $branch['closing_time'],
            $now
        );

    } catch (ApiException $error) {

        if ($error->status === 422 &&
            isset($error->details['start_at'])) {
            return null;
        }

        throw $error;
    }
}


/**
 * Find active branches in the same city.
 */
function alternative_branches(
    array $currentBranch
): array {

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
        WHERE city = :city
          AND id <> :branch_id
          AND is_active = 1
        ORDER BY branch_code ASC
    ");

    $stmt->execute([
        'city' => $currentBranch['city'],
        'branch_id' => $currentBranch['id']
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/**
 * Generate alternative slots for the same local date.
 */
function alternative_time_slots(
    array $branch,
    DateTimeImmutable $requestedStart,
    DateTimeImmutable $now
): array {

    $timezone = new DateTimeZone(
        'Asia/Ho_Chi_Minh'
    );

    $localStart = $requestedStart
        ->setTimezone($timezone);

    $date = $localStart->format('Y-m-d');

    $opening = new DateTimeImmutable(
        $date . ' ' . $branch['opening_time'],
        $timezone
    );

    $closing = new DateTimeImmutable(
        $date . ' ' . $branch['closing_time'],
        $timezone
    );

    $slots = [];

    // Generate slots on the same 30-minute grid as the UI.
    $minuteOfDay =
        (int) $opening->format('H') * 60 +
        (int) $opening->format('i');

    $firstMinute = (int) ceil(
        $minuteOfDay / 30
    ) * 30;

    $slot = (new DateTimeImmutable(
        $date . ' 00:00:00',
        $timezone
    ))->modify("+{$firstMinute} minutes");

    if ($slot < $opening) {
        $slot = $slot->modify('+30 minutes');
    }

    while ($slot < $closing) {

        if ($slot > $now &&
            $slot != $requestedStart) {

            $endAt = alternative_booking_end(
                $branch,
                $slot,
                $now
            );

            if ($endAt !== null) {

                $slots[] = [
                    'start_at' => $slot,
                    'end_at' => $endAt
                ];
            }
        }

        $slot = $slot->modify('+30 minutes');
    }

    // Sort by distance from the requested time.
    // If distances are equal, earlier time comes first.
    usort(
        $slots,
        static function (
            array $a,
            array $b
        ) use ($requestedStart): int {

            $target = $requestedStart->getTimestamp();

            $distanceA = abs(
                $a['start_at']->getTimestamp() - $target
            );

            $distanceB = abs(
                $b['start_at']->getTimestamp() - $target
            );

            return ($distanceA <=> $distanceB)
                ?: (
                    $a['start_at']->getTimestamp()
                    <=>
                    $b['start_at']->getTimestamp()
                );
        }
    );

    return $slots;
}


/**
 * Find alternative branches and time slots.
 *
 * This service is read-only.
 * It never creates or holds a reservation.
 */
function get_customer_alternatives(
    int $branchId,
    DateTimeImmutable $startAt,
    int $partySize,
    ?string $areaType = null
): array {

    validate_id($branchId, 'branch_id');
    validate_party_size($partySize);

    if ($areaType !== null) {

        validate_enum(
            $areaType,
            'area_type',
            ['indoor', 'outdoor', 'vip', 'quiet']
        );
    }

    $utc = new DateTimeZone('UTC');

    $startAt = $startAt->setTimezone($utc);

    $now = new DateTimeImmutable(
        'now',
        $utc
    );

    // Validate the original branch and booking window.
    $currentBranch = get_availability_branch(
        $branchId
    );

    validate_booking_window(
        $startAt,
        $currentBranch['opening_time'],
        $currentBranch['closing_time'],
        $now
    );

    // Quiet areas cannot accommodate more than four guests.
    if ($areaType === 'quiet' && $partySize > 4) {
        return [];
    }

    $alternatives = [];

    /* ======================================================
       A. SAME CITY, SAME TIME, DIFFERENT BRANCH
       ====================================================== */

    foreach (
        alternative_branches($currentBranch)
        as $branch
    ) {

        $endAt = alternative_booking_end(
            $branch,
            $startAt,
            $now
        );

        if ($endAt === null) {
            continue;
        }

        $count = alternative_available_count(
            (int) $branch['id'],
            $startAt,
            $partySize,
            $areaType
        );

        if ($count > 0) {

            $alternatives[] = build_alternative(
                $branch,
                $startAt,
                $endAt,
                $count
            );
        }
    }

    /* ======================================================
       B. SAME BRANCH, SAME DATE, DIFFERENT TIME
       ====================================================== */

    $timeCount = 0;

    $slots = alternative_time_slots(
        $currentBranch,
        $startAt,
        $now
    );

    foreach ($slots as $slot) {

        $count = alternative_available_count(
            $branchId,
            $slot['start_at'],
            $partySize,
            $areaType
        );

        if ($count === 0) {
            continue;
        }

        $alternatives[] = build_alternative(
            $currentBranch,
            $slot['start_at'],
            $slot['end_at'],
            $count
        );

        $timeCount++;

        if ($timeCount >= 3) {
            break;
        }
    }

    return $alternatives;
}
