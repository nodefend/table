<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../backend/repositories/reservation_repository.php';


$pdo = db();


echo "========================================\n";
echo "RESERVATION REPOSITORY TEST\n";
echo "========================================\n";


try {

    $pdo->beginTransaction();


    // Test 01: Lock an existing table.

    echo "\nTC01 - Lock existing table\n";

    $table = lock_reservation_table(
        $pdo,
        215
    );

    if ($table === null) {

        throw new RuntimeException(
            'TC01 FAILED: Table not found.'
        );

    }

    print_r($table);

    echo "TC01 PASS\n";


    // Test 02: Retrieve the booking context.

    echo "\nTC02 - Get booking context\n";

    $context = get_reservation_booking_context(
        $pdo,
        215
    );

    if (

        $context === null ||

        $context['branch_id'] !== 8 ||

        $context['area_id'] !== 30 ||

        $context['capacity'] !== 4

    ) {

        throw new RuntimeException(
            'TC02 FAILED: Invalid booking context.'
        );

    }

    print_r($context);

    echo "TC02 PASS\n";


    // Test 03: Lock a nonexistent table.

    echo "\nTC03 - Nonexistent table\n";

    $missingTable = lock_reservation_table(
        $pdo,
        9007199254740991
    );

    if ($missingTable !== null) {

        throw new RuntimeException(
            'TC03 FAILED: Expected null.'
        );

    }

    echo "TC03 PASS\n";


    // Test 04: Check a future booking interval.

    echo "\nTC04 - Check reservation overlap\n";

    $timezone = new DateTimeZone(
        'Asia/Ho_Chi_Minh'
    );

    $startAt = new DateTimeImmutable(
        'tomorrow 18:00:00',
        $timezone
    );

    $endAt = $startAt->modify(
        '+90 minutes'
    );


    $overlap = has_reservation_overlap(

        $pdo,

        215,

        $startAt,

        $endAt

    );

    echo "Start: " .
        $startAt->format(DATE_ATOM) . "\n";

    echo "End: " .
        $endAt->format(DATE_ATOM) . "\n";

    echo "Overlap: " .
        ($overlap ? 'true' : 'false') . "\n";


    // Do not overwrite existing booking data.

    if ($overlap) {

        echo "TC04: Existing reservation detected.\n";

        throw new RuntimeException(
            'Choose another available interval for insertion tests.'
        );

    }

    echo "TC04 PASS\n";


    // Test 05: Insert a temporary reservation.

    echo "\nTC05 - Insert temporary reservation\n";

    $code = 'TF-TEST-' .

        strtoupper(
            bin2hex(random_bytes(8))
        );


    $reservationId = insert_reservation(

        $pdo,

        $code,

        215,

        'Repository Test',

        '0000000001',

        4,

        $startAt,

        $endAt,

        'Temporary repository test'

    );

    echo "Reservation ID: " .
        $reservationId . "\n";

    echo "TC05 PASS\n";


    // Test 06: Read ReservationPublic.

    echo "\nTC06 - Get ReservationPublic\n";

    $reservation = get_reservation_public_by_id(

        $pdo,

        $reservationId

    );

    if (

        $reservation === null ||

        $reservation['reservation_code'] !== $code ||

        $reservation['status'] !== 'pending' ||

        array_key_exists('phone', $reservation) ||

        array_key_exists('id', $reservation)

    ) {

        throw new RuntimeException(
            'TC06 FAILED: Invalid public reservation.'
        );

    }

    print_r($reservation);

    echo "TC06 PASS\n";


    // Test 07: Detect the newly inserted reservation.

    echo "\nTC07 - Detect overlap after insertion\n";

    $overlap = has_reservation_overlap(

        $pdo,

        215,

        $startAt,

        $endAt

    );

    if (!$overlap) {

        throw new RuntimeException(
            'TC07 FAILED: Overlap was not detected.'
        );

    }

    echo "TC07 PASS\n";


    // Test 08: Adjacent intervals are allowed.

    echo "\nTC08 - Adjacent interval\n";

    $adjacentStart = $endAt;

    $adjacentEnd = $adjacentStart->modify(
        '+90 minutes'
    );

    $adjacentOverlap = has_reservation_overlap(

        $pdo,

        215,

        $adjacentStart,

        $adjacentEnd

    );

    if ($adjacentOverlap) {

        throw new RuntimeException(
            'TC08: Another reservation overlaps the adjacent interval.'
        );

    }

    echo "TC08 PASS\n";


    // Roll back the temporary reservation.

    $pdo->rollBack();

    echo "\nTransaction rolled back.\n";


    // Test 09: Verify that the test reservation was removed.

    echo "\nTC09 - Verify rollback\n";

    $reservationAfterRollback =
        get_reservation_public_by_id(

            $pdo,

            $reservationId

        );

    if ($reservationAfterRollback !== null) {

        throw new RuntimeException(
            'TC09 FAILED: Reservation still exists.'
        );

    }

    echo "TC09 PASS\n";


    echo "\n========================================\n";
    echo "ALL REPOSITORY TESTS PASSED\n";
    echo "========================================\n";


} catch (Throwable $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

        echo "\nTransaction rolled back.\n";

    }

    echo "\nTEST STOPPED: " .
        $error->getMessage() . "\n";

    exit(1);

}
