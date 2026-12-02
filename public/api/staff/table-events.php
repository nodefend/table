<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../backend/middleware/staff_auth.php';
require_once __DIR__ . '/../../../backend/helpers/events.php';

api_run(function (): void {
    api_require_method('GET');
    $user = staff_require_user();
    session_write_close();
    validate_fields($_GET, ['branch_id', 'bootstrap', 'since_id']);
    $branchId = staff_require_branch($user, $_GET['branch_id'] ?? null);

    $bootstrap = isset($_GET['bootstrap']);
    $hasCursor = isset($_GET['since_id']);
    if ($bootstrap && ($hasCursor || $_GET['bootstrap'] !== '1')) {
        invalid_field('bootstrap', 'Dùng bootstrap=1 riêng, hoặc gửi since_id.');
    }
    $sinceId = $bootstrap ? null : validate_int($_GET['since_id'] ?? null, 'since_id', 0);

    $assertScope = static function (int $scope) use ($user): void {
        $account = staff_find_active_account($user['id']);
        if ($account === null) {
            throw new ApiException(401, 'UNAUTHENTICATED', 'Vui lòng đăng nhập lại.');
        }
        staff_require_branch(staff_public_user($account), $scope);
    };

    $pdo = db();
    if ($sinceId === null) {
        $result = event_bootstrap($pdo);
        $assertScope($branchId);
    } else {
        // Contract giới hạn tối đa 20 giây; .env chỉ được giảm, không được tăng.
        $timeout = staff_config_int('LONG_POLL_TIMEOUT_SECONDS', 20, 1, 20);
        $result = wait_for_events($pdo, $branchId, $sinceId, $assertScope, $timeout);
    }
    if (!session_start(['read_and_close' => true, 'use_cookies' => false, 'cache_limiter' => ''])) {
        throw new RuntimeException('Could not recheck staff session');
    }
    if (($_SESSION['staff_user_id'] ?? null) !== $user['id']) {
        throw new ApiException(401, 'UNAUTHENTICATED', 'Vui lòng đăng nhập lại.');
    }

    api_success($result);
});
