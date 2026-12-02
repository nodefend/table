<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER CHANGE PASSWORD API
 * =========================================================
 *
 * POST /api/customer/change-password.php
 *
 * Change authenticated customer password.
 */

require_once __DIR__
    . '/../../../backend/services/customer_auth_service.php';

api_run(function (): void {

    customer_auth_no_cache();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

        header('Allow: POST');

        throw new ApiException(
            405,
            'METHOD_NOT_ALLOWED',
            'Phương thức yêu cầu không được hỗ trợ.'
        );

    }

    if ($_GET !== []) {

        throw new ApiException(
            400,
            'INVALID_QUERY',
            'API đổi mật khẩu không hỗ trợ query parameters.'
        );

    }

    $input = json_body(8192);

    $result = customer_auth_change_password_service(
        $input
    );

    api_success(
        $result,
        'Đổi mật khẩu thành công.'
    );

});