<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../../backend/helpers/response.php';

require_once __DIR__ .
    '/../../../backend/helpers/validation.php';

require_once __DIR__ .
    '/../../../backend/repositories/table_repository.php';


api_run(function (): void {

    // 1. Only allow GET requests.
    api_require_method('GET');


    // 2. Validate supported query parameters.
    validate_fields(
        $_GET,
        [
            'branch_id',
            'area_id',
            'start_at'
        ],
        [
            'branch_id'
        ]
    );


    // 3. Validate the required branch ID.
    $branchId = validate_id(
        $_GET['branch_id'],
        'branch_id'
    );


    // 4. Validate the optional area ID.
    $areaId = isset($_GET['area_id'])

        ? validate_id(
            $_GET['area_id'],
            'area_id'
        )

        : null;


    // 5. Validate the optional viewing datetime.
    $startAt = isset($_GET['start_at'])

        ? validate_datetime(
            $_GET['start_at'],
            'start_at'
        )

        : null;


    // 6. Retrieve table information.
    $tables = get_customer_tables(
        $branchId,
        $areaId,
        $startAt
    );


    // 7. Return the JSON response.
    api_success($tables);

});
