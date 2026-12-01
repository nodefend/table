<?php

declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/benchmark_page.php';

$session = bench_page_session();

?>
<!DOCTYPE html>
<html lang="vi">

<head>

    <?php
    bench_page_head(
        'AJAX Fetch',
        $session,
        ['fetch-bench.js']
    );
    ?>

</head>

<body>

    <?php
    bench_observer_body(
        'Benchmark: AJAX Fetch',
        $session,
        [],
        'Cập nhật'
    );
    ?>

</body>

</html>