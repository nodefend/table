<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../backend/middleware/staff_auth.php';

api_run(function (): void {
    api_require_method('POST');
    staff_require_user();
    staff_require_csrf();
    validate_fields(json_body(), []);
    staff_destroy_session();
    api_success();
});