<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../../backend/helpers/response.php';

require_once __DIR__ .
    '/../../../backend/helpers/validation.php';

require_once __DIR__ .
    '/../../../backend/services/alternative_service.php';


api_run(static function (): void {

    api_require_method('GET');

    $input = $_GET;

    validate_fields(
        $input,

        [
            'branch_id',
            'start_at',
            'party_size',
            'area_type'
        ],

        [
            'branch_id',
            'start_at',
            'party_size'
        ]
    );

    $branchId = validate_id(
        $input['branch_id'],
        'branch_id'
    );

    $startAt = validate_datetime(
        $input['start_at'],
        'start_at'
    );

    $partySize = validate_party_size(
        $input['party_size']
    );

    $areaType = null;

    if (array_key_exists('area_type', $input)) {

        $areaType = validate_enum(
            $input['area_type'],
            'area_type',
            [
                'indoor',
                'outdoor',
                'vip',
                'quiet'
            ]
        );
    }

    $alternatives = get_customer_alternatives(
        $branchId,
        $startAt,
        $partySize,
        $areaType
    );

    api_success($alternatives);

});
