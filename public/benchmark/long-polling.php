<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/benchmark_page.php';
$session = bench_page_session();
?>
<!doctype html>
<html lang="vi">
<head>
    <?php bench_page_head('Long Polling', $session, ['long-polling-bench.js']); ?>
</head>
<body>
    <?php bench_observer_body('Benchmark: Long Polling', $session); ?>
</body>
</html>
