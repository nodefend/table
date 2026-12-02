<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER REGISTER API
 * =========================================================
 *
 * POST /api/customer/register.php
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

            'API đăng ký không hỗ trợ query parameters.'

        );

    }

    $input = json_body(8192);

    $customer = customer_auth_register(
        $input
    );

    api_success(

        $customer,

        'Đăng ký tài khoản thành công.',

        201

    );

});