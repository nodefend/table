<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../../backend/helpers/response.php';

require_once __DIR__ .
    '/../../../backend/helpers/validation.php';

require_once __DIR__ .
    '/../../../backend/repositories/area_repository.php';

api_run(function (): void {

    // Only allow GET requests.
    api_require_method('GET');

    // Validate query parameters.
    validate_fields(
        $_GET,
        ['branch_id'],
        ['branch_id']
    );

    // Validate branch ID.
    $branchId = validate_id(
        $_GET['branch_id'],
        'branch_id'
    );

    // Retrieve active areas.
    $areas = get_active_areas($branchId);

    // Return JSON response.
    api_success($areas);

});