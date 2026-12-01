<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/events.php';

require_once __DIR__ . '/../repositories/table_repository.php';
require_once __DIR__ . '/../repositories/reservation_repository.php';

require_once __DIR__ . '/availability_service.php';


/* ==========================================================
   01. VALIDATE RESERVATION INPUT
   ========================================================== */

/**
 * Validate and normalize customer reservation data.
 *
 * No database writes are performed in this function.
 */
function validate_reservation_input(array $input): array
{
    // Define supported request fields.

    $allowedFields = [
        'branch_id',
        'table_id',
        'customer_name',
        'phone',
        'party_size',
        'start_at',
        'note'
    ];


    // Define required request fields.

    $requiredFields = [
        'branch_id',
        'table_id',
        'customer_name',
        'phone',
        'party_size',
        'start_at'
    ];


    // Reject unsupported or missing fields.

    validate_fields(
        $input,
        $allowedFields,
        $requiredFields
    );


    // Validate the selected branch.

    $branchId = validate_id(
        $input['branch_id'],
        'branch_id'
    );


    // Validate the selected table.

    $tableId = validate_id(
        $input['table_id'],
        'table_id'
    );


    // Validate the customer name.

    $customerName = validate_text(
        $input['customer_name'],
        'customer_name',
        120
    );


    // Normalize and validate the phone number.

    $phone = validate_phone(
        $input['phone']
    );


    // Validate the number of guests.

    $partySize = validate_party_size(
        $input['party_size']
    );


    // Validate and normalize datetime to UTC.

    $startAt = validate_datetime(
        $input['start_at'],
        'start_at'
    );


    // Validate optional customer notes.

    $note = null;

    if (
        array_key_exists('note', $input) &&
        $input['note'] !== null
    ) {

        $note = validate_text(
            $input['note'],
            'note',
            500,
            true
        );

        if ($note === '') {
            $note = null;
        }

    }


    // Return normalized booking data.

    return [
        'branch_id' => $branchId,
        'table_id' => $tableId,
        'customer_name' => $customerName,
        'phone' => $phone,
        'party_size' => $partySize,
        'start_at' => $startAt,
        'note' => $note
    ];

}


/* ==========================================================
   02. GENERATE RESERVATION CODE
   ========================================================== */

/**
 * Generate an unpredictable reservation code.
 *
 * The database UNIQUE constraint provides
 * the final uniqueness guarantee.
 */
function generate_reservation_code(): string
{
    return 'TF-' . strtoupper(
        bin2hex(random_bytes(16))
    );
}


/* ==========================================================
   03. VALIDATE BOOKING CONTEXT
   ========================================================== */

/**
 * Validate the locked booking context.
 *
 * All business decisions must use current
 * database values rather than frontend data.
 */
function validate_reservation_booking_context(
    array $context,
    array $data,
    DateTimeImmutable $now
): DateTimeImmutable {

    // Verify that the table belongs to
    // the requested branch.

    if (
        $context['branch_id'] !== $data['branch_id']
    ) {

        invalid_field(
            'table_id',
            'Bàn không thuộc chi nhánh đã chọn.'
        );

    }


    // Verify that the branch is active.

    if (!$context['branch_is_active']) {

        throw new ApiException(
            409,
            'BRANCH_UNAVAILABLE',
            'Chi nhánh hiện không hoạt động.'
        );

    }


    // Verify that the restaurant area is active.

    if (!$context['area_is_active']) {

        invalid_field(
            'table_id',
            'Khu vực của bàn hiện không hoạt động.'
        );

    }


    // Validate seating capacity and quiet-area rules.

    validate_table_fit(
        $data['party_size'],
        $context['capacity'],
        $context['area_type']
    );


    // Validate the booking window.
    //
    // This helper checks:
    // - The requested time is not in the past.
    // - The configured reservation duration.
    // - Local branch opening and closing hours.
    //
    // It returns the calculated end time in UTC.

    $endAt = validate_booking_window(
        $data['start_at'],
        $context['opening_time'],
        $context['closing_time'],
        $now
    );


    // Evaluate physical table status.
    //
    // Reservation overlap is checked separately
    // using a locking database query.

    $displayStatus = calculate_customer_table_status(

        $context['physical_status'],

        false,

        $data['start_at'],

        $now

    );


    // Reject tables that cannot currently
    // accept the requested booking.

    if (
        in_array(
            $displayStatus,
            [
                'out_of_service',
                'occupied',
                'cleaning'
            ],
            true
        )
    ) {

        throw new ApiException(

            409,

            'TABLE_UNAVAILABLE',

            'Bàn hiện không khả dụng cho khung giờ đã chọn.'

        );

    }


    return $endAt;

}


/* ==========================================================
   04. CHECK RESERVATION CONFLICT
   ========================================================== */

/**
 * Ensure that no active reservation overlaps
 * the requested booking interval.
 *
 * The selected restaurant table must already
 * be locked inside the current transaction.
 */
function assert_reservation_no_overlap(
    PDO $pdo,
    int $tableId,
    DateTimeImmutable $startAt,
    DateTimeImmutable $endAt
): void {

    $hasOverlap = has_reservation_overlap(

        $pdo,

        $tableId,

        $startAt,

        $endAt

    );


    if ($hasOverlap) {

        throw new ApiException(

            409,

            'TABLE_ALREADY_BOOKED',

            'Bàn đã được đặt trong khung giờ này. '
            . 'Vui lòng chọn bàn hoặc thời gian khác.'

        );

    }

}


/* ==========================================================
   05. INSERT RESERVATION WITH UNIQUE CODE
   ========================================================== */

/**
 * Insert a pending reservation using a random code.
 *
 * Retry only when the reservation code
 * violates its UNIQUE constraint.
 */
function create_pending_reservation(
    PDO $pdo,
    array $data,
    DateTimeImmutable $endAt
): int {

    $maxAttempts = 3;


    for (
        $attempt = 1;
        $attempt <= $maxAttempts;
        $attempt++
    ) {

        $reservationCode =
            generate_reservation_code();


        try {

            return insert_reservation(

                $pdo,

                $reservationCode,

                $data['table_id'],

                $data['customer_name'],

                $data['phone'],

                $data['party_size'],

                $data['start_at'],

                $endAt,

                $data['note']

            );


        } catch (PDOException $error) {

            // MySQL/MariaDB duplicate-key error.

            $driverCode = (int) (
                $error->errorInfo[1] ?? 0
            );


            // Retry only reservation-code collisions.

            $isCodeCollision =

                $driverCode === 1062 &&

                str_contains(

                    strtolower(
                        $error->getMessage()
                    ),

                    'reservation_code'

                );


            // Propagate unrelated database errors.

            if (
                !$isCodeCollision ||
                !$pdo->inTransaction()
            ) {

                throw $error;

            }


            // Stop after the maximum retry attempts.

            if ($attempt === $maxAttempts) {

                throw new RuntimeException(

                    'Unable to generate a unique reservation code.',

                    0,

                    $error

                );

            }

        }

    }


    throw new RuntimeException(
        'Reservation insertion failed.'
    );

}


/* ==========================================================
   06. CREATE RESERVATION SERVICE
   ========================================================== */

/**
 * Create a customer reservation.
 *
 * Business transaction:
 *
 * 1. Validate and normalize customer input.
 * 2. Validate the requested branch.
 * 3. Lock the selected restaurant table.
 * 4. Retrieve the current booking context.
 * 5. Revalidate booking conditions.
 * 6. Check reservation overlaps.
 * 7. Insert a pending reservation.
 * 8. Retrieve ReservationPublic.
 * 9. Append reservation.created event.
 * 10. Commit and return the public reservation.
 */
function create_reservation(array $input): array
{
    // Validate input before acquiring database locks.

    $data = validate_reservation_input(
        $input
    );


    // Reject nonexistent or inactive branches.
    //
    // Branch activity will be checked again
    // using the locked booking context.

    get_availability_branch(
        $data['branch_id']
    );


    // Retrieve the shared database connection.

    $pdo = db();


    // Execute the reservation as one transaction.

    return db_transaction(

        $pdo,

        function (PDO $pdo) use ($data): array {


            /* ----------------------------------------------
               STEP 1. LOCK THE SELECTED RESTAURANT TABLE
               ---------------------------------------------- */

            $table = lock_reservation_table(

                $pdo,

                $data['table_id']

            );


            if ($table === null) {

                invalid_field(

                    'table_id',

                    'Bàn không tồn tại hoặc không hợp lệ.'

                );

            }


            // Reject tables outside the requested branch.

            if (
                $table['branch_id'] !==
                $data['branch_id']
            ) {

                invalid_field(

                    'table_id',

                    'Bàn không thuộc chi nhánh đã chọn.'

                );

            }


            /* ----------------------------------------------
               STEP 2. RETRIEVE CURRENT BOOKING CONTEXT
               ---------------------------------------------- */

            $context = get_reservation_booking_context(

                $pdo,

                $data['table_id']

            );


            if ($context === null) {

                invalid_field(

                    'table_id',

                    'Không tìm thấy thông tin bàn hợp lệ.'

                );

            }


            /* ----------------------------------------------
               STEP 3. REVALIDATE BOOKING CONDITIONS
               ---------------------------------------------- */

            // Obtain the current time after acquiring locks.
            //
            // A request may have waited for another
            // database transaction to finish.

            $now = new DateTimeImmutable(

                'now',

                new DateTimeZone('UTC')

            );


            $endAt = validate_reservation_booking_context(

                $context,

                $data,

                $now

            );


            /* ----------------------------------------------
               STEP 4. CHECK RESERVATION OVERLAP
               ---------------------------------------------- */

            assert_reservation_no_overlap(

                $pdo,

                $data['table_id'],

                $data['start_at'],

                $endAt

            );


            /* ----------------------------------------------
               STEP 5. INSERT PENDING RESERVATION
               ---------------------------------------------- */

            $reservationId = create_pending_reservation(

                $pdo,

                $data,

                $endAt

            );


            /* ----------------------------------------------
               STEP 6. RETRIEVE RESERVATION PUBLIC DATA
               ---------------------------------------------- */

            $reservation = get_reservation_public_by_id(

                $pdo,

                $reservationId

            );


            if ($reservation === null) {

                throw new RuntimeException(

                    'Created reservation could not be retrieved.'

                );

            }


            /* ----------------------------------------------
               STEP 7. APPEND RESERVATION CREATED EVENT
               ---------------------------------------------- */

            // Acquire the event sentinel lock only
            // after completing business operations.
            //
            // Do not include customer information
            // in the event payload.

            append_event(

                $pdo,

                $context['branch_id'],

                'reservation.created',

                $reservationId,

                [

                    'table_id' => $context['table_id'],

                    'status' => 'pending'

                ]

            );


            /* ----------------------------------------------
               STEP 8. RETURN THE RESULT
               ---------------------------------------------- */

            // db_transaction() commits the transaction
            // before returning this result to the caller.
            //
            // Any thrown exception rolls back both
            // the reservation and its change event.

            return $reservation;

        }

    );

}
