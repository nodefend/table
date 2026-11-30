<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../backend/helpers/response.php';
require_once __DIR__ . '/../../../backend/helpers/validation.php';
require_once __DIR__ . '/../../../backend/services/reservation_service.php';


/**
 * Customer Reservation API
 *
 * Endpoint:
 * POST /api/customer/reservations.php
 *
 * Creates a new customer reservation with pending status.
 *
 * Request fields:
 * - branch_id
 * - table_id
 * - customer_name
 * - phone
 * - party_size
 * - start_at
 * - note (optional)
 *
 * Success:
 * HTTP 201 Created
 * ReservationPublic
 */

api_run(function (): void {

    /* ======================================================
       STEP 1. VALIDATE HTTP METHOD
       ====================================================== */

    api_require_method('POST');


    /* ======================================================
       STEP 2. READ JSON REQUEST BODY
       ====================================================== */

    $input = json_body();


    /* ======================================================
       STEP 3. CREATE RESERVATION
       ====================================================== */

    $reservation = create_reservation(
        $input
    );


    /* ======================================================
       STEP 4. RETURN SUCCESS RESPONSE
       ====================================================== */

    api_success(
        $reservation,
        'Created',
        201
    );

});
