<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER LOGOUT API
 * =========================================================
 *
 * POST /api/customer/logout.php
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

            'API đăng xuất không hỗ trợ query parameters.'

        );

    }

    $result = customer_auth_logout();

    api_success(

        $result,

        'Đăng xuất thành công.'

    );

});