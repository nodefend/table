<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../backend/services/reservation_service.php';


if (PHP_SAPI !== 'cli') {
    exit(1);
}


/* ==========================================================
   01. TEST HELPERS
   ========================================================== */

function rollback_assert(
    bool $condition,
    string $message
): void {

    if (!$condition) {

        throw new RuntimeException($message);

    }

}


/**
 * Capture the current database state.
 */
function rollback_snapshot(PDO $pdo): array
{
    $sql = "
        SELECT
            (SELECT COUNT(*)
             FROM reservations)
                AS reservations,

            (SELECT COUNT(*)
             FROM change_events)
                AS events,

            (SELECT payload
             FROM change_events
             WHERE id = 0)
                AS sentinel_payload,

            (SELECT created_at
             FROM change_events
             WHERE id = 0)
                AS sentinel_created_at
    ";


    $row = $pdo
        ->query($sql)
        ->fetch(PDO::FETCH_ASSOC);


    rollback_assert(

        $row !== false &&
        $row['sentinel_payload'] !== null,

        'Cannot retrieve database snapshot.'

    );


    return [

        'reservations' =>
            (int) $row['reservations'],

        'events' =>
            (int) $row['events'],

        'last_event_id' =>
            event_sequence(
                $row['sentinel_payload']
            ),

        'sentinel_payload' =>
            $row['sentinel_payload'],

        'sentinel_created_at' =>
            $row['sentinel_created_at']

    ];

}


/**
 * Count reservations created by this test.
 */
function rollback_count_test_reservations(
    PDO $pdo,
    string $customerName
): int {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM reservations
        WHERE customer_name = ?
    ");


    $stmt->execute([
        $customerName
    ]);


    return (int) $stmt->fetchColumn();

}


/**
 * Verify that no transaction remains active.
 */
function rollback_assert_transaction_closed(
    PDO $pdo
): void {

    rollback_assert(

        !$pdo->inTransaction(),

        'Database transaction is still active.'

    );

}


/* ==========================================================
   02. TEST CONFIGURATION
   ========================================================== */

$runId = strtoupper(
    bin2hex(random_bytes(4))
);


$tableId = 220;

$branchId = 8;

$partySize = 4;


$timezone = new DateTimeZone(
    'Asia/Ho_Chi_Minh'
);


$utc = new DateTimeZone('UTC');


$startAt = new DateTimeImmutable(
    '+3 days',
    $timezone
);


$startAt = $startAt->setTime(
    18,
    0,
    0
);


$endAt = $startAt->modify(

    '+' .
    customer_reservation_duration_minutes() .
    ' minutes'

);


$triggerInsert =
    'tf_test_rb_insert_' . $runId;


$triggerUpdate =
    'tf_test_rb_update_' . $runId;


$createdTriggers = [];


$pdo = null;

$passed = false;

$cleanupSuccessful = true;


/* ==========================================================
   03. TEST INPUT
   ========================================================== */

$inputA = [

    'branch_id' => $branchId,

    'table_id' => $tableId,

    'customer_name' =>
        "Rollback {$runId} A",

    'phone' => '0000000008',

    'party_size' => $partySize,

    'start_at' =>
        $startAt->format(DATE_ATOM),

    'note' =>
        "RB14 rollback insert fault {$runId}"

];


$inputB = [

    'branch_id' => $branchId,

    'table_id' => $tableId,

    'customer_name' =>
        "Rollback {$runId} B",

    'phone' => '0000000009',

    'party_size' => $partySize,

    'start_at' =>
        $startAt->format(DATE_ATOM),

    'note' =>
        "RB14 rollback update fault {$runId}"

];


/* ==========================================================
   04. TEST HEADER
   ========================================================== */

echo "========================================\n";
echo "RESERVATION ROLLBACK TEST\n";
echo "========================================\n";

echo "Run ID: {$runId}\n";
echo "Branch ID: {$branchId}\n";
echo "Table ID: {$tableId}\n";

echo "Start: " .
    $startAt->format(DATE_ATOM) .
    PHP_EOL;

echo "End: " .
    $endAt->format(DATE_ATOM) .
    PHP_EOL;


/* ==========================================================
   05. EXECUTE TESTS
   ========================================================== */

try {

    /* ------------------------------------------------------
       TC01 - VERIFY LOCAL DATABASE
       ------------------------------------------------------ */

    echo "\nTC01 - Verify local test environment\n";


    rollback_assert(

        tf_config('APP_ENV', '') ===
            'development',

        'Rollback test requires development environment.'

    );


    rollback_assert(

        in_array(

            tf_config('DB_HOST'),

            [
                'localhost',
                '127.0.0.1',
                '::1'
            ],

            true

        ),

        'Rollback test requires a local database.'

    );


    $pdo = db();


    rollback_assert_transaction_closed(
        $pdo
    );


    $database = $pdo
        ->query('SELECT DATABASE()')
        ->fetchColumn();


    rollback_assert(

        $database === 'tableflow',

        'Unexpected database name.'

    );


    $pdo->exec("
        SET @tf_rb_fault_mode = NULL,
            @tf_rb_insert_seen = 0,
            @tf_rb_update_seen = 0,
            @tf_rb_reservation_seen = 0,
            @tf_rb_event_seen = 0
    ");


    echo "Database: {$database}\n";

    echo "TC01 PASS\n";


    /* ------------------------------------------------------
       TC02 - DATABASE BASELINE
       ------------------------------------------------------ */

    echo "\nTC02 - Capture database baseline\n";


    $before = rollback_snapshot(
        $pdo
    );


    print_r($before);


    echo "TC02 PASS\n";


    /* ------------------------------------------------------
       TC03 - VERIFY TEST TABLE
       ------------------------------------------------------ */

    echo "\nTC03 - Verify available test table\n";


    $pdo->beginTransaction();


    try {

        $table = lock_reservation_table(
            $pdo,
            $tableId
        );


        rollback_assert(

            $table !== null,

            'Test table does not exist.'

        );


        rollback_assert(

            (int) $table['branch_id'] ===
                $branchId,

            'Unexpected test branch.'

        );


        rollback_assert(

            (int) $table['capacity'] >=
                $partySize,

            'Insufficient table capacity.'

        );


        rollback_assert(

            $table['physical_status'] !==
                'out_of_service',

            'Test table is unavailable.'

        );


        $overlap = has_reservation_overlap(

            $pdo,

            $tableId,

            $startAt->setTimezone($utc),

            $endAt->setTimezone($utc)

        );


        rollback_assert(

            !$overlap,

            'Test table already has a reservation.'

        );


        echo "Table: " .
            $table['table_number'] .
            PHP_EOL;


    } finally {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

    }


    echo "TC03 PASS\n";


    /* ------------------------------------------------------
       TC04 - INSTALL FAULT INJECTION TRIGGERS
       ------------------------------------------------------ */

    echo "\nTC04 - Install fault injection triggers\n";


    /*
     * Trigger A:
     * Fail when reservation.created is inserted.
     *
     * Confirm the reservation row already exists
     * inside the current transaction.
     */

    $sqlInsert = "
        CREATE TRIGGER `{$triggerInsert}`

        BEFORE INSERT ON change_events

        FOR EACH ROW

        BEGIN

            IF COALESCE(
                @tf_rb_fault_mode,
                ''
            ) = 'insert'

            AND NEW.event_type =
                'reservation.created'

            THEN

                SET @tf_rb_insert_seen = 1;

                SET @tf_rb_reservation_seen = (

                    SELECT COUNT(*)

                    FROM reservations

                    WHERE id = NEW.entity_id

                );

                SIGNAL SQLSTATE '45000'

                    SET MESSAGE_TEXT =
                        'TF_RB_INSERT_EVENT_FAULT';

            END IF;

        END
    ";


    $pdo->exec($sqlInsert);


    $createdTriggers[] =
        $triggerInsert;


    /*
     * Trigger B:
     * Fail when the sentinel is updated.
     *
     * Confirm that the change event has already
     * been inserted into the transaction.
     */

    $sqlUpdate = "
        CREATE TRIGGER `{$triggerUpdate}`

        BEFORE UPDATE ON change_events

        FOR EACH ROW

        BEGIN

            IF COALESCE(
                @tf_rb_fault_mode,
                ''
            ) = 'update'

            AND OLD.id = 0

            THEN

                SET @tf_rb_update_seen = 1;

                SET @tf_rb_event_seen = (

                    SELECT COUNT(*)

                    FROM change_events

                    WHERE id = CAST(

                        JSON_UNQUOTE(

                            JSON_EXTRACT(
                                NEW.payload,
                                '$.last_id'
                            )

                        ) AS UNSIGNED

                    )

                    AND event_type =
                        'reservation.created'

                );

                SIGNAL SQLSTATE '45000'

                    SET MESSAGE_TEXT =
                        'TF_RB_UPDATE_SENTINEL_FAULT';

            END IF;

        END
    ";


    $pdo->exec($sqlUpdate);


    $createdTriggers[] =
        $triggerUpdate;


    echo "INSERT fault trigger installed.\n";

    echo "UPDATE fault trigger installed.\n";

    echo "TC04 PASS\n";


    /* ------------------------------------------------------
       TC05 - SCENARIO A: FAIL EVENT INSERT
       ------------------------------------------------------ */

    echo "\nTC05 - Force change event INSERT failure\n";


    $pdo->exec("
        SET @tf_rb_fault_mode = 'insert',
            @tf_rb_insert_seen = 0,
            @tf_rb_reservation_seen = 0
    ");


    $caughtInsertFault = false;


    try {

        create_reservation($inputA);


    } catch (PDOException $error) {

        rollback_assert(

            (string) $error->getCode() ===
                '45000' &&

            str_contains(

                $error->getMessage(),

                'TF_RB_INSERT_EVENT_FAULT'

            ),

            'Unexpected database exception: ' .
                $error->getMessage()

        );


        $caughtInsertFault = true;


        echo "Expected INSERT failure detected.\n";


    } finally {

        $pdo->exec("
            SET @tf_rb_fault_mode = NULL
        ");

    }


    rollback_assert(

        $caughtInsertFault,

        'Expected INSERT fault was not triggered.'

    );


    $insertSeen = (int) $pdo
        ->query('SELECT @tf_rb_insert_seen')
        ->fetchColumn();


    $reservationSeen = (int) $pdo
        ->query('SELECT @tf_rb_reservation_seen')
        ->fetchColumn();


    rollback_assert(

        $insertSeen === 1 &&

        $reservationSeen === 1,

        'Could not prove reservation insertion '
        . 'before the event failure.'

    );


    echo "Reservation existed before event failure.\n";

    echo "TC05 PASS\n";


    /* ------------------------------------------------------
       TC06 - VERIFY SCENARIO A ROLLBACK
       ------------------------------------------------------ */

    echo "\nTC06 - Verify rollback after INSERT fault\n";


    $afterInsertFault =
        rollback_snapshot($pdo);


    rollback_assert(

        $afterInsertFault === $before,

        'Database changed after INSERT fault.'

    );


    rollback_assert(

        rollback_count_test_reservations(

            $pdo,

            $inputA['customer_name']

        ) === 0,

        'Reservation was not rolled back.'

    );


    rollback_assert_transaction_closed(
        $pdo
    );


    print_r($afterInsertFault);


    echo "Reservation rolled back.\n";

    echo "No event created.\n";

    echo "Sentinel unchanged.\n";

    echo "TC06 PASS\n";


    /* ------------------------------------------------------
       TC07 - SCENARIO B: FAIL SENTINEL UPDATE
       ------------------------------------------------------ */

    echo "\nTC07 - Force event sentinel UPDATE failure\n";


    $pdo->exec("
        SET @tf_rb_fault_mode = 'update',
            @tf_rb_update_seen = 0,
            @tf_rb_event_seen = 0
    ");


    $caughtUpdateFault = false;


    try {

        create_reservation($inputB);


    } catch (PDOException $error) {

        rollback_assert(

            (string) $error->getCode() ===
                '45000' &&

            str_contains(

                $error->getMessage(),

                'TF_RB_UPDATE_SENTINEL_FAULT'

            ),

            'Unexpected database exception: ' .
                $error->getMessage()

        );


        $caughtUpdateFault = true;


        echo "Expected UPDATE failure detected.\n";


    } finally {

        $pdo->exec("
            SET @tf_rb_fault_mode = NULL
        ");

    }


    rollback_assert(

        $caughtUpdateFault,

        'Expected UPDATE fault was not triggered.'

    );


    $updateSeen = (int) $pdo
        ->query('SELECT @tf_rb_update_seen')
        ->fetchColumn();


    $eventSeen = (int) $pdo
        ->query('SELECT @tf_rb_event_seen')
        ->fetchColumn();


    rollback_assert(

        $updateSeen === 1 &&

        $eventSeen === 1,

        'Could not prove event insertion '
        . 'before sentinel failure.'

    );


    echo "Change event existed before sentinel failure.\n";

    echo "TC07 PASS\n";


    /* ------------------------------------------------------
       TC08 - VERIFY SCENARIO B ROLLBACK
       ------------------------------------------------------ */

    echo "\nTC08 - Verify rollback after UPDATE fault\n";


    $afterUpdateFault =
        rollback_snapshot($pdo);


    rollback_assert(

        $afterUpdateFault === $before,

        'Database changed after UPDATE fault.'

    );


    rollback_assert(

        rollback_count_test_reservations(

            $pdo,

            $inputB['customer_name']

        ) === 0,

        'Reservation was not rolled back.'

    );


    rollback_assert_transaction_closed(
        $pdo
    );


    print_r($afterUpdateFault);


    echo "Reservation rolled back.\n";

    echo "Inserted change event rolled back.\n";

    echo "Sentinel unchanged.\n";

    echo "TC08 PASS\n";


    /* ------------------------------------------------------
       TC09 - VERIFY TABLE LOCK RELEASE
       ------------------------------------------------------ */

    echo "\nTC09 - Verify table lock release\n";


    /*
     * Create a separate PDO connection.
     *
     * Lock acquisition on a different connection
     * confirms the previous transaction is no
     * longer holding the restaurant table lock.
     */

    $host = tf_config('DB_HOST');

    $port = tf_config('DB_PORT');

    $name = tf_config('DB_NAME');


    $verificationPdo = new PDO(

        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",

        tf_config('DB_USER'),

        tf_config('DB_PASSWORD'),

        [

            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
                false

        ]

    );


    $verificationPdo->exec("
        SET time_zone = '+00:00'
    ");


    $verificationPdo->exec("
        SET SESSION innodb_lock_wait_timeout = 3
    ");


    $verificationPdo->beginTransaction();


    try {

        $table = lock_reservation_table(

            $verificationPdo,

            $tableId

        );


        rollback_assert(

            $table !== null,

            'Cannot lock table after rollback.'

        );


        $overlap = has_reservation_overlap(

            $verificationPdo,

            $tableId,

            $startAt->setTimezone($utc),

            $endAt->setTimezone($utc)

        );


        rollback_assert(

            !$overlap,

            'Test table remains reserved after rollback.'

        );


        echo "Independent connection acquired table lock.\n";

        echo "Table has no overlapping reservation.\n";


    } finally {

        if (
            $verificationPdo->inTransaction()
        ) {

            $verificationPdo->rollBack();

        }

    }


    $verificationPdo = null;


    echo "TC09 PASS\n";


    /* ------------------------------------------------------
       TC10 - REMOVE FAULT INJECTION AND VERIFY DATABASE
       ------------------------------------------------------ */

    echo "\nTC10 - Remove triggers and verify final state\n";


    foreach (
        $createdTriggers as $trigger
    ) {

        $pdo->exec(
            "DROP TRIGGER IF EXISTS `{$trigger}`"
        );

    }


    $createdTriggers = [];


    $stmt = $pdo->prepare("
        SELECT COUNT(*)

        FROM information_schema.TRIGGERS

        WHERE TRIGGER_SCHEMA = DATABASE()

        AND TRIGGER_NAME IN (?, ?)
    ");


    $stmt->execute([

        $triggerInsert,

        $triggerUpdate

    ]);


    rollback_assert(

        (int) $stmt->fetchColumn() === 0,

        'Temporary triggers were not removed.'

    );


    $final = rollback_snapshot(
        $pdo
    );


    rollback_assert(

        $final === $before,

        'Final database state differs from baseline.'

    );


    rollback_assert_transaction_closed(
        $pdo
    );


    print_r($final);


    echo "Temporary triggers removed.\n";

    echo "Database baseline preserved.\n";

    echo "TC10 PASS\n";


    $passed = true;


} catch (Throwable $error) {

    echo "\nFAIL: " .

        $error->getMessage() .

        PHP_EOL;


} finally {

    /* ======================================================
       06. GUARANTEED CLEANUP ATTEMPT
       ====================================================== */

    if ($pdo instanceof PDO) {

        if ($pdo->inTransaction()) {

            try {

                $pdo->rollBack();

            } catch (Throwable $error) {

                $cleanupSuccessful = false;

                echo "ROLLBACK CLEANUP ERROR: " .

                    $error->getMessage() .

                    PHP_EOL;

            }

        }


        try {

            $pdo->exec("
                SET @tf_rb_fault_mode = NULL
            ");

        } catch (Throwable $error) {

            $cleanupSuccessful = false;

            echo "SESSION CLEANUP ERROR: " .

                $error->getMessage() .

                PHP_EOL;

        }


        foreach (
            $createdTriggers as $trigger
        ) {

            try {

                $pdo->exec(

                    "DROP TRIGGER IF EXISTS `{$trigger}`"

                );


                echo "Removed trigger: {$trigger}\n";


            } catch (Throwable $error) {

                $cleanupSuccessful = false;


                echo "TRIGGER CLEANUP ERROR: " .

                    $trigger .

                    PHP_EOL;


                echo $error->getMessage() .

                    PHP_EOL;

            }

        }

    }

}


/* ==========================================================
   07. TEST SUMMARY
   ========================================================== */

echo "\n========================================\n";


if ($passed && $cleanupSuccessful) {

    echo "Passed: 10/10\n";

    echo "ALL ROLLBACK TESTS PASSED\n";

    echo "No test reservation retained.\n";

    echo "Database baseline preserved.\n";

    echo "Temporary triggers removed.\n";


} else {

    echo "ROLLBACK TEST FAILED\n";

    echo "Check database and trigger cleanup.\n";

}


echo "========================================\n";


exit(
    $passed && $cleanupSuccessful
        ? 0
        : 1
);
