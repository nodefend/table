<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../../backend/helpers/response.php';

require_once __DIR__ .
    '/../../../backend/helpers/validation.php';

require_once __DIR__ .
    '/../../../backend/helpers/customer_lookup_limit.php';

require_once __DIR__ .
    '/../../../backend/services/reservation_lookup_service.php';

api_run(static function (): void {

    api_require_method('POST');

    // Credentials must not be submitted in the URL.
    if (!empty($_GET)) {

        throw new ApiException(
            400,
            'INVALID_REQUEST',
            'Vui lòng gửi thông tin tra cứu bằng JSON body.'
        );
    }

    customer_lookup_rate_limit();

    $input = json_body(4096);

    $reservation =
        lookup_customer_reservation($input);

    api_success($reservation);
});
