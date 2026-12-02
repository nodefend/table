<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/events.php';

require_once __DIR__ . '/../repositories/table_repository.php';
require_once __DIR__ . '/../repositories/reservation_repository.php';
require_once __DIR__ . '/../repositories/customer_auth_repository.php';

require_once __DIR__ . '/availability_service.php';


/* 01. Validate reservation input */

/**
 * Validate and normalize customer reservation data.
 *
 * No database writes are performed in this function.
 */

function validate_reservation_input(array $input): array
{
    // 01.1. Define supported request fields

    $allowedFields = [
        'branch_id',
        'table_id',
        'customer_name',
        'phone',
        'party_size',
        'start_at',
        'note'
    ];

    // 01.2. Define required request fields

    $requiredFields = [
        'branch_id',
        'table_id',
        'customer_name',
        'phone',
        'party_size',
        'start_at'
    ];

    // 01.3. Reject unsupported or missing fields

    validate_fields(
        $input,
        $allowedFields,
        $requiredFields
    );

    // 01.4. Validate selected branch

    $branchId = validate_id(
        $input['branch_id'],
        'branch_id'
    );

    // 01.5. Validate selected table

    $tableId = validate_id(
        $input['table_id'],
        'table_id'
    );

    // 01.6. Validate customer name

    $customerName = validate_text(
        $input['customer_name'],
        'customer_name',
        120
    );

    // 01.7. Normalize and validate phone number

    $phone = validate_phone(
        $input['phone']
    );

    // 01.8. Validate number of guests

    $partySize = validate_party_size(
        $input['party_size']
    );

    // 01.9. Validate and normalize datetime to UTC

    $startAt = validate_datetime(
        $input['start_at'],
        'start_at'
    );

    // 01.10. Validate optional customer notes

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

    // 01.11. Return normalized booking data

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


/* 02. Generate reservation code */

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


/* 03. Validate booking context */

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

    // 03.1. Verify table belongs to requested branch

    if (
        $context['branch_id'] !==
        $data['branch_id']
    ) {
        invalid_field(
            'table_id',
            'Bàn không thuộc chi nhánh đã chọn.'
        );
    }

    // 03.2. Verify branch is active

    if (!$context['branch_is_active']) {
        throw new ApiException(
            409,
            'BRANCH_UNAVAILABLE',
            'Chi nhánh hiện không hoạt động.'
        );
    }

    // 03.3. Verify restaurant area is active

    if (!$context['area_is_active']) {
        invalid_field(
            'table_id',
            'Khu vực của bàn hiện không hoạt động.'
        );
    }

    // 03.4. Validate seating capacity and quiet-area rules

    validate_table_fit(
        $data['party_size'],
        $context['capacity'],
        $context['area_type']
    );

    // 03.5. Validate booking window
    //
    // Checks the requested time, reservation duration,
    // and local branch opening and closing hours.
    //
    // Returns the calculated end time in UTC.

    $endAt = validate_booking_window(
        $data['start_at'],
        $context['opening_time'],
        $context['closing_time'],
        $now
    );

    // 03.6. Evaluate physical table status
    //
    // Reservation overlap is checked separately
    // using a locking database query.

    $displayStatus = calculate_customer_table_status(
        $context['physical_status'],
        false,
        $data['start_at'],
        $now
    );

    // 03.7. Reject unavailable tables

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

    // 03.8. Return calculated reservation end time

    return $endAt;
}


/* 04. Check reservation conflict */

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

    // 04.1. Check overlapping reservations

    $hasOverlap = has_reservation_overlap(
        $pdo,
        $tableId,
        $startAt,
        $endAt
    );

    // 04.2. Reject conflicting reservation

    if ($hasOverlap) {
        throw new ApiException(
            409,
            'TABLE_ALREADY_BOOKED',
            'Bàn đã được đặt trong khung giờ này. '
            . 'Vui lòng chọn bàn hoặc thời gian khác.'
        );
    }
}


/* 05. Insert reservation with unique code */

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

    // 05.1. Configure maximum insertion attempts

    $maxAttempts = 3;

    for (
        $attempt = 1;
        $attempt <= $maxAttempts;
        $attempt++
    ) {

        // 05.2. Generate reservation code

        $reservationCode =
            generate_reservation_code();

        try {

            // 05.3. Insert pending reservation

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

            // 05.4. Detect MySQL/MariaDB duplicate-key error

            $driverCode = (int) (
                $error->errorInfo[1] ?? 0
            );

            // 05.5. Retry only reservation-code collisions

            $isCodeCollision =
                $driverCode === 1062 &&
                str_contains(
                    strtolower(
                        $error->getMessage()
                    ),
                    'reservation_code'
                );

            // 05.6. Propagate unrelated database errors

            if (
                !$isCodeCollision ||
                !$pdo->inTransaction()
            ) {
                throw $error;
            }

            // 05.7. Stop after maximum retry attempts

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


/* 06. Create reservation service */

/**
 * Create a guest or authenticated customer reservation.
 *
 * Business transaction:
 *
 * 1. Validate and normalize customer input.
 * 2. Validate the requested branch.
 * 3. Lock the selected restaurant table.
 * 4. Retrieve the current booking context.
 * 5. Revalidate booking conditions.
 * 6. Check reservation overlaps.
 * 7. Validate authenticated customer account.
 * 8. Insert a pending reservation.
 * 9. Link the reservation to the customer account.
 * 10. Retrieve ReservationPublic.
 * 11. Append reservation.created event.
 * 12. Commit and return the public reservation.
 *
 * Customer ID must be resolved from the server session.
 *
 * Guest bookings use a null customer ID.
 *
 * The reservation, customer ownership and change event
 * must be committed within the same database transaction.
 */

function create_reservation(
    array $input,
    ?int $customerId = null
): array {

    // 06.1. Validate and normalize reservation input

    $data = validate_reservation_input(
        $input
    );

    // 06.2. Validate requested branch
    //
    // Branch activity will be checked again
    // using the locked booking context.

    get_availability_branch(
        $data['branch_id']
    );

    // 06.3. Retrieve shared database connection

    $pdo = db();

    // 06.4. Execute reservation transaction

    return db_transaction(
        $pdo,

        function (PDO $pdo) use (
            $data,
            $customerId
        ): array {

            // 06.4.1. Lock selected restaurant table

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

            // 06.4.2. Validate table branch

            if (
                $table['branch_id'] !==
                $data['branch_id']
            ) {
                invalid_field(
                    'table_id',
                    'Bàn không thuộc chi nhánh đã chọn.'
                );
            }

            // 06.4.3. Retrieve current booking context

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

            // 06.4.4. Revalidate booking conditions
            //
            // Obtain the current time after acquiring locks.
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

            // 06.4.5. Check reservation overlap

            assert_reservation_no_overlap(
                $pdo,
                $data['table_id'],
                $data['start_at'],
                $endAt
            );

            // 06.4.6. Validate authenticated customer
            //
            // Guest bookings skip this operation.
            // Lock the customer row to prevent concurrent
            // account changes before ownership is recorded.

            if ($customerId !== null) {

                $stmt = $pdo->prepare("
                    SELECT
                        id,
                        is_active

                    FROM customers

                    WHERE id = :customer_id

                    FOR UPDATE
                ");

                $stmt->execute([
                    'customer_id' => $customerId
                ]);

                $customer = $stmt->fetch(
                    PDO::FETCH_ASSOC
                );

                if (
                    !$customer ||
                    (int) $customer['is_active'] !== 1
                ) {
                    throw new ApiException(
                        401,
                        'CUSTOMER_SESSION_EXPIRED',
                        'Tài khoản không còn khả dụng. '
                        . 'Vui lòng đăng nhập lại.'
                    );
                }
            }

            // 06.4.7. Insert pending reservation

            $reservationId = create_pending_reservation(
                $pdo,
                $data,
                $endAt
            );

            // 06.4.8. Link reservation to customer account
            //
            // The customer ID comes from the server session,
            // never from the frontend request body.
            //
            // The reservation and its ownership record
            // must be saved within the same transaction.

            if ($customerId !== null) {

                customer_auth_link_reservation(
                    $pdo,
                    $customerId,
                    $reservationId
                );
            }

            // 06.4.9. Retrieve reservation public data

            $reservation = get_reservation_public_by_id(
                $pdo,
                $reservationId
            );

            if ($reservation === null) {
                throw new RuntimeException(
                    'Created reservation could not be retrieved.'
                );
            }

            // 06.4.10. Append reservation created event
            //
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

            // 06.4.11. Return reservation result
            //
            // db_transaction() commits before returning
            // this result to the caller.
            //
            // Any thrown exception rolls back the reservation,
            // customer ownership and change event.

            return $reservation;
        }
    );
}