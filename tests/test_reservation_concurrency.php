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

function concurrency_assert(
    bool $condition,
    string $message
): void {

    if (!$condition) {
        throw new RuntimeException($message);
    }

}


function concurrency_snapshot(PDO $pdo): array
{
    $sql = "
        SELECT
            (SELECT COUNT(*)
             FROM reservations)
                AS reservations,

            (SELECT COUNT(*)
             FROM change_events)
                AS events,

            (SELECT JSON_EXTRACT(payload, '$.last_id')
             FROM change_events
             WHERE id = 0)
                AS last_event_id
    ";

    $row = $pdo
        ->query($sql)
        ->fetch(PDO::FETCH_ASSOC);

    concurrency_assert(
        $row !== false &&
        $row['last_event_id'] !== null,
        'Cannot retrieve database snapshot.'
    );

    return [
        'reservations' =>
            (int) $row['reservations'],

        'events' =>
            (int) $row['events'],

        'last_event_id' =>
            (int) $row['last_event_id']
    ];
}


function concurrency_read_messages(
    string $path
): array {

    if (!is_file($path)) {
        return [];
    }

    $messages = [];

    $lines = file(
        $path,
        FILE_IGNORE_NEW_LINES |
        FILE_SKIP_EMPTY_LINES
    );

    foreach ($lines ?: [] as $line) {

        $message = json_decode(
            $line,
            true
        );

        if (is_array($message)) {
            $messages[] = $message;
        }

    }

    return $messages;
}


function concurrency_get_message(
    string $path,
    string $phase
): ?array {

    foreach (
        concurrency_read_messages($path)
        as $message
    ) {

        if (($message['phase'] ?? '') === $phase) {
            return $message;
        }

    }

    return null;
}


/* ==========================================================
   02. START AN INDEPENDENT PHP WORKER
   ========================================================== */

function concurrency_start_worker(
    string $worker,
    string $runId,
    int $tableId,
    string $startAt,
    string $tempDir
): array {

    $stdoutPath =
        $tempDir . DIRECTORY_SEPARATOR .
        "worker_{$worker}.out";

    $stderrPath =
        $tempDir . DIRECTORY_SEPARATOR .
        "worker_{$worker}.err";


    $command = [
        PHP_BINARY,

        __DIR__ .
            DIRECTORY_SEPARATOR .
            'reservation_worker.php',

        $worker,

        $runId,

        (string) $tableId,

        $startAt
    ];


    $descriptorSpec = [
        0 => ['pipe', 'r'],
        1 => ['file', $stdoutPath, 'w'],
        2 => ['file', $stderrPath, 'w']
    ];


    $process = proc_open(
        $command,
        $descriptorSpec,
        $pipes,
        dirname(__DIR__),
        null,
        ['bypass_shell' => true]
    );


    concurrency_assert(
        is_resource($process),
        "Cannot start worker {$worker}."
    );


    fclose($pipes[0]);


    return [
        'worker' => $worker,

        'process' => $process,

        'stdout' => $stdoutPath,

        'stderr' => $stderrPath
    ];

}


/* ==========================================================
   03. VERIFY REAL DATABASE LOCK WAITING
   ========================================================== */

function concurrency_waiting_connections(
    PDO $pdo,
    array $connectionIds
): array {

    $sql = "
        SELECT DISTINCT
            trx.trx_mysql_thread_id

        FROM information_schema.INNODB_LOCK_WAITS AS waits

        INNER JOIN information_schema.INNODB_TRX AS trx
            ON trx.trx_id = waits.requesting_trx_id
    ";


    $rows = $pdo
        ->query($sql)
        ->fetchAll(PDO::FETCH_COLUMN);


    $waiting = array_map(
        'intval',
        $rows
    );


    return array_values(
        array_intersect(
            $connectionIds,
            $waiting
        )
    );

}


/* ==========================================================
   04. TEST CONFIGURATION
   ========================================================== */

$runId = strtoupper(
    bin2hex(random_bytes(4))
);

$tableId = 219;

$timezone = new DateTimeZone(
    'Asia/Ho_Chi_Minh'
);

$utc = new DateTimeZone('UTC');


$startAt = new DateTimeImmutable(
    '+2 days',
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


$startAtString = $startAt->format(
    DATE_ATOM
);


$tempDir =
    sys_get_temp_dir() .
    DIRECTORY_SEPARATOR .
    'tableflow_concurrency_' .
    $runId;


$workers = [];
$pdo = null;
$passed = false;


echo "========================================\n";
echo "RESERVATION CONCURRENCY TEST\n";
echo "========================================\n";

echo "Run ID: {$runId}\n";
echo "Table ID: {$tableId}\n";
echo "Start: {$startAtString}\n";

echo "End: " .
    $endAt->format(DATE_ATOM) .
    PHP_EOL;


/* ==========================================================
   05. EXECUTE THE TEST
   ========================================================== */

try {

    concurrency_assert(
        function_exists('proc_open'),
        'proc_open is unavailable.'
    );


    concurrency_assert(
        mkdir($tempDir, 0700, true),
        'Cannot create temporary directory.'
    );


    $pdo = db();


    /* ------------------------------------------------------
       TC01 - DATABASE BASELINE
       ------------------------------------------------------ */

    echo "\nTC01 - Database baseline\n";


    $before = concurrency_snapshot($pdo);


    print_r($before);


    echo "TC01 PASS\n";


    /* ------------------------------------------------------
       TC02 - VERIFY TEST TABLE
       ------------------------------------------------------ */

    echo "\nTC02 - Verify test table\n";


    $pdo->beginTransaction();


    $table = lock_reservation_table(
        $pdo,
        $tableId
    );


    concurrency_assert(
        $table !== null,
        'Test table does not exist.'
    );


    concurrency_assert(
        (int) $table['branch_id'] === 8,
        'Unexpected branch.'
    );


    concurrency_assert(
        (int) $table['capacity'] >= 4,
        'Insufficient seating capacity.'
    );


    concurrency_assert(
        $table['physical_status'] !== 'out_of_service',
        'Test table is out of service.'
    );


    $overlap = has_reservation_overlap(
        $pdo,

        $tableId,

        $startAt->setTimezone($utc),

        $endAt->setTimezone($utc)
    );


    concurrency_assert(
        !$overlap,
        'Test table is already booked. Choose another slot.'
    );


    echo "Table: " .
        $table['table_number'] .
        PHP_EOL;


    echo "Controller is holding table lock.\n";

    echo "TC02 PASS\n";


    /* ------------------------------------------------------
       TC03 - START TWO PHP WORKERS
       ------------------------------------------------------ */

    echo "\nTC03 - Start independent workers\n";


    foreach (['A', 'B'] as $worker) {

        $workers[$worker] =
            concurrency_start_worker(

                $worker,

                $runId,

                $tableId,

                $startAtString,

                $tempDir

            );

    }


    $readyDeadline =
        microtime(true) + 8;


    $readyA = null;
    $readyB = null;


    do {

        $readyA = concurrency_get_message(
            $workers['A']['stdout'],
            'ready'
        );


        $readyB = concurrency_get_message(
            $workers['B']['stdout'],
            'ready'
        );


        if ($readyA && $readyB) {
            break;
        }


        usleep(100000);


    } while (
        microtime(true) < $readyDeadline
    );


    concurrency_assert(
        $readyA !== null &&
        $readyB !== null,
        'Workers did not become ready.'
    );


    $connectionA =
        (int) $readyA['connection_id'];

    $connectionB =
        (int) $readyB['connection_id'];


    concurrency_assert(
        $connectionA !== $connectionB,
        'Workers are sharing a database connection.'
    );


    echo "Worker A connection: {$connectionA}\n";
    echo "Worker B connection: {$connectionB}\n";

    echo "TC03 PASS\n";


    /* ------------------------------------------------------
       TC04 - VERIFY BOTH WORKERS WAIT FOR LOCKS
       ------------------------------------------------------ */

    echo "\nTC04 - Verify actual lock contention\n";


    $waitingDeadline =
        microtime(true) + 8;


    $waiting = [];


    do {

        $waiting = concurrency_waiting_connections(
            $pdo,
            [
                $connectionA,
                $connectionB
            ]
        );


        if (count($waiting) === 2) {
            break;
        }


        usleep(100000);


    } while (
        microtime(true) < $waitingDeadline
    );


    concurrency_assert(
        count($waiting) === 2,

        'Could not prove that both workers '
        . 'were waiting for database locks.'
    );


    echo "Both workers are waiting for database locks.\n";

    echo "TC04 PASS\n";


    /* ------------------------------------------------------
       TC05 - RELEASE THE CONTROLLER LOCK
       ------------------------------------------------------ */

    echo "\nTC05 - Release table lock\n";


    $pdo->commit();


    echo "Controller lock released.\n";

    echo "TC05 PASS\n";


    /* ------------------------------------------------------
       TC06 - COLLECT WORKER RESULTS
       ------------------------------------------------------ */

    echo "\nTC06 - Collect worker results\n";


    $resultDeadline =
        microtime(true) + 30;


    do {

        $allFinished = true;


        foreach ($workers as $worker) {

            $status = proc_get_status(
                $worker['process']
            );


            if ($status['running']) {

                $allFinished = false;

            }

        }


        if ($allFinished) {
            break;
        }


        usleep(100000);


    } while (
        microtime(true) < $resultDeadline
    );


    concurrency_assert(
        $allFinished,
        'Workers exceeded the test timeout.'
    );


    $resultA = concurrency_get_message(
        $workers['A']['stdout'],
        'result'
    );


    $resultB = concurrency_get_message(
        $workers['B']['stdout'],
        'result'
    );


    concurrency_assert(
        $resultA !== null &&
        $resultB !== null,
        'Missing worker results.'
    );


    echo "\nWorker A:\n";

    print_r($resultA);


    echo "\nWorker B:\n";

    print_r($resultB);


    echo "TC06 PASS\n";


    /* ------------------------------------------------------
       TC07 - EXACTLY ONE SUCCESS AND ONE CONFLICT
       ------------------------------------------------------ */

    echo "\nTC07 - Verify booking outcomes\n";


    $results = [
        $resultA,
        $resultB
    ];


    $statuses = array_map(
        fn(array $result): int =>
            (int) $result['status'],

        $results
    );


    sort($statuses);


    concurrency_assert(
        $statuses === [201, 409],
        'Expected one success and one conflict.'
    );


    foreach ($results as $result) {

        if ($result['status'] === 409) {

            concurrency_assert(
                $result['code'] ===
                    'TABLE_ALREADY_BOOKED',

                'Unexpected conflict error code.'
            );

            concurrency_assert(
                $result['success'] === false,

                'Conflicting worker reported success.'
            );

        } else {

            concurrency_assert(
                $result['success'] === true &&
                $result['reservation_status'] ===
                    'pending',

                'Unexpected successful reservation.'
            );

        }

    }


    echo "Exactly one worker created a reservation.\n";

    echo "The other worker was rejected with HTTP-equivalent 409.\n";

    echo "TC07 PASS\n";


    /* ------------------------------------------------------
       TC08 - VERIFY DATABASE COUNTS
       ------------------------------------------------------ */

    echo "\nTC08 - Verify database counts\n";


    $after = concurrency_snapshot($pdo);


    print_r($after);


    concurrency_assert(

        $after['reservations'] ===
            $before['reservations'] + 1,

        'Unexpected reservation count.'

    );


    concurrency_assert(

        $after['events'] ===
            $before['events'] + 1,

        'Unexpected event count.'

    );


    concurrency_assert(

        $after['last_event_id'] ===
            $before['last_event_id'] + 1,

        'Unexpected sentinel value.'

    );


    echo "TC08 PASS\n";


    /* ------------------------------------------------------
       TC09 - VERIFY THE CREATED RESERVATION
       ------------------------------------------------------ */

    echo "\nTC09 - Verify reservation record\n";


    $stmt = $pdo->prepare("
        SELECT
            id,
            reservation_code,
            table_id,
            customer_name,
            party_size,
            status
        FROM reservations
        WHERE customer_name IN (
            :customer_a,
            :customer_b
        )
    ");


    $stmt->execute([
        'customer_a' =>
            "Concurrency {$runId} A",

        'customer_b' =>
            "Concurrency {$runId} B"
    ]);


    $reservations = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );


    concurrency_assert(
        count($reservations) === 1,
        'Expected exactly one test reservation.'
    );


    $reservation = $reservations[0];


    concurrency_assert(

        (int) $reservation['table_id'] ===
            $tableId &&

        (int) $reservation['party_size'] === 4 &&

        $reservation['status'] === 'pending',

        'Invalid reservation record.'

    );


    $winner = $resultA['status'] === 201
        ? $resultA
        : $resultB;


    concurrency_assert(

        $reservation['reservation_code'] ===
            $winner['reservation_code'],

        'Reservation code does not match winner.'

    );


    print_r($reservation);


    echo "TC09 PASS\n";


    /* ------------------------------------------------------
       TC10 - VERIFY CHANGE EVENT
       ------------------------------------------------------ */

    echo "\nTC10 - Verify change event\n";


    $stmt = $pdo->prepare("
        SELECT
            id,
            branch_id,
            event_type,
            entity_id,
            payload
        FROM change_events
        WHERE entity_id = :reservation_id
          AND event_type = 'reservation.created'
    ");


    $stmt->execute([
        'reservation_id' =>
            $reservation['id']
    ]);


    $events = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );


    concurrency_assert(
        count($events) === 1,
        'Expected exactly one reservation event.'
    );


    $event = $events[0];


    $payload = json_decode(
        $event['payload'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );


    concurrency_assert(

        (int) $event['branch_id'] === 8 &&

        (int) $event['id'] ===
            $after['last_event_id'] &&

        (int) ($payload['table_id'] ?? 0) ===
            $tableId &&

        ($payload['status'] ?? null) ===
            'pending' &&

        count($payload) === 2,

        'Invalid change event.'

    );


    print_r($event);


    echo "TC10 PASS\n";


    $passed = true;


} catch (Throwable $error) {

    echo "\nFAIL: " .
        $error->getMessage() .
        PHP_EOL;


} finally {

    /* ======================================================
       06. CLEAN UP TEST RESOURCES
       ====================================================== */

    // Stop outstanding workers before releasing
    // an unfinished controller transaction.

    if (!$passed) {

        foreach ($workers as $worker) {

            if (is_resource($worker['process'])) {

                $status = proc_get_status(
                    $worker['process']
                );

                if ($status['running']) {

                    proc_terminate(
                        $worker['process']
                    );

                }

            }

        }

    }


    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }


    foreach ($workers as $worker) {

        if (is_resource($worker['process'])) {

            proc_close(
                $worker['process']
            );

        }


        if (!$passed) {

            foreach (
                ['stdout', 'stderr']
                as $stream
            ) {

                $path = $worker[$stream];


                if (is_file($path)) {

                    $output = file_get_contents(
                        $path
                    );


                    if (trim($output) !== '') {

                        echo "\nWorker " .
                            $worker['worker'] .
                            " {$stream}:\n";

                        echo $output;

                    }

                }

            }

        }

    }


    // Remove temporary worker log files.

    if (is_dir($tempDir)) {

        foreach (
            glob($tempDir . DIRECTORY_SEPARATOR . '*')
            ?: [] as $file
        ) {

            if (is_file($file)) {
                unlink($file);
            }

        }

        rmdir($tempDir);

    }

}


/* ==========================================================
   07. TEST SUMMARY
   ========================================================== */

echo "\n========================================\n";


if ($passed) {

    echo "Passed: 10/10\n";

    echo "ALL CONCURRENCY TESTS PASSED\n";

    echo "Test reservation retained in local database.\n";

} else {

    echo "CONCURRENCY TEST FAILED\n";

    echo "Check database before running the test again.\n";

}


echo "========================================\n";


exit($passed ? 0 : 1);
