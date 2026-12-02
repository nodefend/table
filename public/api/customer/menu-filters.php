<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../../backend/helpers/response.php';

require_once __DIR__ .
    '/../../../backend/helpers/validation.php';

require_once __DIR__ .
    '/../../../backend/services/customer_menu_service.php';

api_run(static function (): void {

    api_require_method('GET');

    // This endpoint accepts no query parameters.
    validate_fields($_GET, []);

    $filters =
        get_customer_menu_filters();

    api_success($filters);
});
