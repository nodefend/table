<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../backend/services/reservation_service.php';


echo "========================================\n";
echo "RESERVATION SERVICE TEST\n";
echo "========================================\n";


$timezone = new DateTimeZone('Asia/Ho_Chi_Minh');

$startAt = new DateTimeImmutable(
    'tomorrow 18:00:00',
    $timezone
);


$validInput = [
    'branch_id' => 8,
    'table_id' => 215,
    'customer_name' => '  Customer Test  ',
    'phone' => '0000 000 001',
    'party_size' => 4,
    'start_at' => $startAt->format(DATE_ATOM),
    'note' => ''
];


$passed = 0;
$failed = 0;


/* ==========================================================
   TEST HELPERS
   ========================================================== */

/**
 * Execute an individual test case.
 */
function run_reservation_test(
    string $name,
    callable $test
): void {

    global $passed, $failed;

    echo "\n" . $name . "\n";

    try {

        $test();

        $passed++;

        echo "PASS\n";

    } catch (Throwable $error) {

        $failed++;

        echo "FAIL: " .
            $error->getMessage() .
            "\n";

    }

}


/**
 * Verify an expected API exception.
 */
function expect_reservation_api_error(
    callable $work,
    int $expectedStatus,
    string $expectedCode,
    ?string $expectedField = null
): void {

    try {

        $work();

    } catch (ApiException $error) {

        if ($error->status !== $expectedStatus) {

            throw new RuntimeException(
                'Unexpected HTTP status: ' .
                $error->status
            );

        }


        if ($error->errorCode !== $expectedCode) {

            throw new RuntimeException(
                'Unexpected error code: ' .
                $error->errorCode
            );

        }


        if (
            $expectedField !== null &&
            !array_key_exists(
                $expectedField,
                $error->details
            )
        ) {

            throw new RuntimeException(
                'Missing validation field: ' .
                $expectedField
            );

        }


        echo "HTTP: " .
            $error->status . "\n";

        echo "Code: " .
            $error->errorCode . "\n";

        return;

    }


    throw new RuntimeException(
        'Expected ApiException was not thrown.'
    );

}


/* ==========================================================
   TC01. VALID INPUT
   ========================================================== */

run_reservation_test(

    'TC01 - Validate normal input',

    function () use ($validInput) {

        $data = validate_reservation_input(
            $validInput
        );


        if (
            $data['customer_name'] !== 'Customer Test' ||

            $data['phone'] !== '0000000001' ||

            $data['note'] !== null ||

            $data['party_size'] !== 4 ||

            $data['start_at']->format('H:i') !== '11:00'
        ) {

            throw new RuntimeException(
                'Incorrect normalized input.'
            );

        }


        echo "Input normalized successfully.\n";

    }

);


/* ==========================================================
   TC02. MISSING CUSTOMER NAME
   ========================================================== */

run_reservation_test(

    'TC02 - Missing customer name',

    function () use ($validInput) {

        $input = $validInput;

        unset($input['customer_name']);


        expect_reservation_api_error(

            fn() => validate_reservation_input($input),

            422,

            'VALIDATION_ERROR',

            'customer_name'

        );

    }

);


/* ==========================================================
   TC03. INVALID PHONE NUMBER
   ========================================================== */

run_reservation_test(

    'TC03 - Invalid phone number',

    function () use ($validInput) {

        $input = $validInput;

        $input['phone'] = 'invalid-phone';


        expect_reservation_api_error(

            fn() => validate_reservation_input($input),

            422,

            'VALIDATION_ERROR',

            'phone'

        );

    }

);


/* ==========================================================
   TC04. INVALID PARTY SIZE
   ========================================================== */

run_reservation_test(

    'TC04 - Party size exceeds eight',

    function () use ($validInput) {

        $input = $validInput;

        $input['party_size'] = 9;


        expect_reservation_api_error(

            fn() => validate_reservation_input($input),

            422,

            'VALIDATION_ERROR',

            'party_size'

        );

    }

);


/* ==========================================================
   TC05. UNSUPPORTED STATUS FIELD
   ========================================================== */

run_reservation_test(

    'TC05 - Reject client-provided status',

    function () use ($validInput) {

        $input = $validInput;

        $input['status'] = 'confirmed';


        expect_reservation_api_error(

            fn() => validate_reservation_input($input),

            422,

            'VALIDATION_ERROR',

            'status'

        );

    }

);


/* ==========================================================
   TC06. UNSUPPORTED END TIME
   ========================================================== */

run_reservation_test(

    'TC06 - Reject client-provided end time',

    function () use ($validInput) {

        $input = $validInput;

        $input['end_at'] =
            '2027-01-01T20:00:00+07:00';


        expect_reservation_api_error(

            fn() => validate_reservation_input($input),

            422,

            'VALIDATION_ERROR',

            'end_at'

        );

    }

);


/* ==========================================================
   TC07. INVALID DATETIME
   ========================================================== */

run_reservation_test(

    'TC07 - Datetime without timezone',

    function () use ($validInput) {

        $input = $validInput;

        $input['start_at'] =
            '2027-01-01T18:00:00';


        expect_reservation_api_error(

            fn() => validate_reservation_input($input),

            422,

            'VALIDATION_ERROR',

            'start_at'

        );

    }

);


/* ==========================================================
   TC08. NOTE EXCEEDS MAXIMUM LENGTH
   ========================================================== */

run_reservation_test(

    'TC08 - Note exceeds 500 characters',

    function () use ($validInput) {

        $input = $validInput;

        $input['note'] = str_repeat('A', 501);


        expect_reservation_api_error(

            fn() => validate_reservation_input($input),

            422,

            'VALIDATION_ERROR',

            'note'

        );

    }

);


/* ==========================================================
   TC09. RESERVATION CODE FORMAT
   ========================================================== */

run_reservation_test(

    'TC09 - Reservation code format',

    function () {

        $code = generate_reservation_code();


        if (
            !preg_match(
                '/^TF-[A-F0-9]{32}$/D',
                $code
            )
        ) {

            throw new RuntimeException(
                'Invalid reservation code format.'
            );

        }


        if (strlen($code) !== 35) {

            throw new RuntimeException(
                'Invalid reservation code length.'
            );

        }


        echo "Example code: " . $code . "\n";

    }

);


/* ==========================================================
   TC10. GENERATE MULTIPLE RESERVATION CODES
   ========================================================== */

run_reservation_test(

    'TC10 - Generate 1000 reservation codes',

    function () {

        $codes = [];


        for ($i = 0; $i < 1000; $i++) {

            $code = generate_reservation_code();


            if (isset($codes[$code])) {

                throw new RuntimeException(
                    'Duplicate reservation code detected.'
                );

            }


            $codes[$code] = true;

        }


        echo "Generated 1000 distinct codes.\n";

    }

);


/* ==========================================================
   TC11. NONEXISTENT BRANCH
   ========================================================== */

run_reservation_test(

    'TC11 - Nonexistent branch',

    function () use ($validInput) {

        $input = $validInput;

        $input['branch_id'] = 99999;


        expect_reservation_api_error(

            fn() => create_reservation($input),

            404,

            'NOT_FOUND'

        );

    }

);


/* ==========================================================
   TC12. TABLE DOES NOT BELONG TO BRANCH
   ========================================================== */

run_reservation_test(

    'TC12 - Table belongs to another branch',

    function () use ($validInput) {

        $input = $validInput;

        $input['branch_id'] = 1;


        expect_reservation_api_error(

            fn() => create_reservation($input),

            422,

            'VALIDATION_ERROR',

            'table_id'

        );

    }

);


/* ==========================================================
   TC13. INSUFFICIENT TABLE CAPACITY
   ========================================================== */

run_reservation_test(

    'TC13 - Insufficient table capacity',

    function () use ($validInput) {

        $input = $validInput;

        $input['party_size'] = 8;


        expect_reservation_api_error(

            fn() => create_reservation($input),

            422,

            'VALIDATION_ERROR',

            'party_size'

        );

    }

);


/* ==========================================================
   TC14. BOOKING IN THE PAST
   ========================================================== */

run_reservation_test(

    'TC14 - Booking in the past',

    function () use ($validInput) {

        $input = $validInput;

        $input['start_at'] =
            '2020-01-01T18:00:00+07:00';


        expect_reservation_api_error(

            fn() => create_reservation($input),

            422,

            'VALIDATION_ERROR',

            'start_at'

        );

    }

);


/* ==========================================================
   TC15. BOOKING EXCEEDS CLOSING TIME
   ========================================================== */

run_reservation_test(

    'TC15 - Booking exceeds closing time',

    function () use ($validInput, $timezone) {

        $input = $validInput;


        $lateTime = new DateTimeImmutable(

            'tomorrow 21:00:00',

            $timezone

        );


        $input['start_at'] =
            $lateTime->format(DATE_ATOM);


        expect_reservation_api_error(

            fn() => create_reservation($input),

            422,

            'VALIDATION_ERROR',

            'start_at'

        );

    }

);


/* ==========================================================
   TC16. VERIFY TRANSACTION CLEANUP
   ========================================================== */

run_reservation_test(

    'TC16 - Verify transaction cleanup',

    function () {

        if (db()->inTransaction()) {

            throw new RuntimeException(
                'A database transaction is still active.'
            );

        }


        echo "No active transaction remains.\n";

    }

);


/* ==========================================================
   TEST SUMMARY
   ========================================================== */

echo "\n========================================\n";

echo "Passed: $passed\n";

echo "Failed: $failed\n";

echo "Total: " .
    ($passed + $failed) .
    "\n";


if ($failed === 0) {

    echo "ALL SERVICE TESTS PASSED\n";

} else {

    echo "SERVICE TESTS FAILED\n";

}


echo "========================================\n";


exit($failed === 0 ? 0 : 1);
