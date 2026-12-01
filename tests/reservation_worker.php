<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../backend/services/reservation_service.php';


/**
 * Independent reservation worker.
 *
 * Each worker runs in a separate PHP process
 * with its own database connection.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}


if ($argc !== 5) {
    fwrite(
        STDERR,
        "Usage: php reservation_worker.php WORKER RUN_ID TABLE_ID START_AT\n"
    );

    exit(1);
}


$worker = $argv[1];
$runId = $argv[2];
$tableId = (int) $argv[3];
$startAt = $argv[4];


if (!in_array($worker, ['A', 'B'], true)) {
    fwrite(STDERR, "Invalid worker name.\n");
    exit(1);
}


/* ==========================================================
   01. PREPARE RESERVATION INPUT
   ========================================================== */

$input = [
    'branch_id' => 8,

    'table_id' => $tableId,

    'customer_name' =>
        "Concurrency {$runId} {$worker}",

    'phone' => $worker === 'A'
        ? '0000000006'
        : '0000000007',

    'party_size' => 4,

    'start_at' => $startAt,

    'note' =>
        "RB14 concurrency test {$runId} worker {$worker}"
];


/* ==========================================================
   02. CONNECT TO DATABASE
   ========================================================== */

$startedAt = microtime(true);


try {

    $pdo = db();

    // Prevent indefinite database lock waiting.

    $pdo->exec(
        'SET SESSION innodb_lock_wait_timeout = 20'
    );

    $connectionId = (int) $pdo
        ->query('SELECT CONNECTION_ID()')
        ->fetchColumn();


    // Notify the controller that this worker
    // has an independent database connection.

    echo json_encode(
        [
            'phase' => 'ready',
            'worker' => $worker,
            'connection_id' => $connectionId
        ],
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    fflush(STDOUT);


    /* ======================================================
       03. CREATE RESERVATION
       ====================================================== */

    $reservation = create_reservation($input);


    /* ======================================================
       04. SUCCESS RESULT
       ====================================================== */

    $result = [
        'phase' => 'result',

        'worker' => $worker,

        'success' => true,

        'status' => 201,

        'code' => 'CREATED',

        'reservation_code' =>
            $reservation['reservation_code'],

        'reservation_status' =>
            $reservation['status'],

        'table_id' =>
            $reservation['table_id']
    ];


} catch (ApiException $error) {

    $result = [
        'phase' => 'result',

        'worker' => $worker,

        'success' => false,

        'status' => $error->status,

        'code' => $error->errorCode,

        'message' => $error->getMessage()
    ];


} catch (Throwable $error) {

    $result = [
        'phase' => 'result',

        'worker' => $worker,

        'success' => false,

        'status' => 500,

        'code' => 'INTERNAL_ERROR',

        'message' => $error->getMessage()
    ];

}


/* ==========================================================
   05. RETURN WORKER RESULT
   ========================================================== */

$result['elapsed_ms'] = round(
    (microtime(true) - $startedAt) * 1000,
    2
);


echo json_encode(
    $result,
    JSON_UNESCAPED_UNICODE |
    JSON_THROW_ON_ERROR
) . PHP_EOL;


fflush(STDOUT);


exit($result['status'] === 500 ? 1 : 0);
