<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER PROFILE API
 * =========================================================
 *
 * PATCH /api/customer/profile.php
 *
 * Update authenticated customer information.
 */

require_once __DIR__
    . '/../../../backend/services/customer_auth_service.php';

api_run(function (): void {

    customer_auth_no_cache();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'PATCH') {

        header('Allow: PATCH');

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
            'API cập nhật tài khoản không hỗ trợ query parameters.'
        );

    }

    $input = json_body(4096);

    $customer = customer_auth_update_profile_service(
        $input
    );

    api_success(
        $customer,
        'Cập nhật thông tin cá nhân thành công.'
    );

});