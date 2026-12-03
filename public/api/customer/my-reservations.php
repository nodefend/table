<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER RESERVATION HISTORY API
 * =========================================================
 *
 * GET /api/customer/my-reservations.php
 *
 * Optional query parameters:
 * - page
 * - limit
 */

require_once __DIR__
    . '/../../../backend/services/customer_auth_service.php';

api_run(function (): void {

    customer_auth_no_cache();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {

        header('Allow: GET');

        throw new ApiException(
            405,
            'METHOD_NOT_ALLOWED',
            'Phương thức yêu cầu không được hỗ trợ.'
        );

    }

    $result = customer_auth_reservation_history(
        $_GET
    );

    api_success(
        $result,
        'Lấy lịch sử đặt bàn thành công.'
    );

});