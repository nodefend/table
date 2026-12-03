<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../backend/helpers/response.php';
require_once __DIR__ . '/../../../backend/helpers/validation.php';
require_once __DIR__ . '/../../../backend/middleware/customer_auth.php';
require_once __DIR__ . '/../../../backend/services/reservation_service.php';

/**
 * Customer Reservation API
 *
 * Endpoint:
 * POST /api/customer/reservations.php
 *
 * Supports guest and authenticated customer bookings.
 *
 * Request fields:
 * - branch_id
 * - table_id
 * - customer_name
 * - phone
 * - party_size
 * - start_at
 * - note (optional)
 *
 * Success:
 * HTTP 201 Created
 * ReservationPublic
 */

api_run(function (): void {

    // 01. Validate HTTP method

    api_require_method('POST');

    customer_auth_no_cache();


    // 02. Read JSON request body

    $input = json_body();


    // 03. Validate booking mode

    $bookingMode = $_SERVER[
        'HTTP_X_CUSTOMER_BOOKING_MODE'
    ] ?? null;

    if (
        $bookingMode !== null &&
        !in_array(
            $bookingMode,
            ['guest', 'member'],
            true
        )
    ) {
        throw new ApiException(
            400,
            'INVALID_BOOKING_MODE',
            'Chế độ đặt bàn không hợp lệ.'
        );
    }


    // 04. Resolve authenticated customer

    $account = customer_current_account();

    $customerId = null;

    if ($bookingMode === 'member' && $account === null) {
        throw new ApiException(
            401,
            'CUSTOMER_SESSION_EXPIRED',
            'Phiên đăng nhập đã hết hạn. '
            . 'Vui lòng đăng nhập lại trước khi đặt bàn.'
        );
    }


    // 05. Validate authenticated booking

    if ($account !== null) {

        if ($bookingMode === 'guest') {
            throw new ApiException(
                409,
                'CUSTOMER_SESSION_CHANGED',
                'Trạng thái đăng nhập đã thay đổi. '
                . 'Vui lòng kiểm tra lại tài khoản.'
            );
        }

        customer_require_origin();

        customer_require_csrf();

        $customerId = (int) $account['id'];

    }


    // 06. Close session before database operations

    customer_close_session();


    // 07. Create reservation

    $reservation = create_reservation(
        $input,
        $customerId
    );


    // 08. Return success response

    api_success(
        $reservation,
        'Created',
        201
    );

});