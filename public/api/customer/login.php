<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER LOGIN API
 * =========================================================
 *
 * POST /api/customer/login.php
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

            'API đăng nhập không hỗ trợ query parameters.'

        );

    }

    $input = json_body(4096);

    $result = customer_auth_login(
        $input
    );

    api_success(

        $result,

        'Đăng nhập thành công.'

    );

});