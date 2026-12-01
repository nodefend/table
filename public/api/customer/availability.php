<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../../backend/helpers/response.php';

require_once __DIR__ .
    '/../../../backend/helpers/validation.php';

require_once __DIR__ .
    '/../../../backend/services/availability_service.php';


api_run(function (): void {

    // 1. Only allow GET requests.

    api_require_method('GET');


    // 2. Validate supported and required parameters.

    validate_fields(
        $_GET,

        [
            'branch_id',
            'start_at',
            'party_size',
            'area_id'
        ],

        [
            'branch_id',
            'start_at',
            'party_size'
        ]
    );


    // 3. Validate the branch ID.

    $branchId = validate_id(
        $_GET['branch_id'],
        'branch_id'
    );


    // 4. Validate the requested start time.
    //
    // The validation helper converts
    // the ISO 8601 datetime to UTC.

    $startAt = validate_datetime(
        $_GET['start_at'],
        'start_at'
    );


    // 5. Validate the number of guests.

    $partySize = validate_party_size(
        $_GET['party_size']
    );


    // 6. Validate the optional area ID.

    $areaId = isset($_GET['area_id'])

        ? validate_id(
            $_GET['area_id'],
            'area_id'
        )

        : null;


    // 7. Find suitable tables.

    $tables = find_available_tables(
        $branchId,
        $startAt,
        $partySize,
        $areaId
    );


    // 8. Return the result.
    //
    // An empty list is a valid response.

    api_success($tables);

});
