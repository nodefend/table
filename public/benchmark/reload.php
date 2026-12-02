<?php

declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/benchmark_page.php';
require_once __DIR__ . '/../../backend/repositories/table_repository.php';

$session = bench_page_session();

$tables = get_customer_tables(
    $session['config']['branch_id']
);

?>
<!DOCTYPE html>
<html lang="vi">

<head>

    <?php
    bench_page_head(
        'Full-page Reload',
        $session,
        ['reload-bench.js']
    );
    ?>

</head>

<body>

    <?php
    bench_observer_body(
        'Benchmark: Full-page Reload',
        $session,
        $tables,
        'Tải lại trang'
    );
    ?>

</body>

</html>