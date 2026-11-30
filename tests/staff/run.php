<?php
declare(strict_types=1);

/*
 * Test Staff Flow — chạy bằng một lệnh từ thư mục gốc repo:
 *     php tests/staff/run.php              (test API)
 *     php tests/staff/run.php --browser    (thêm test giao diện bằng Chrome headless)
 *
 * Các bước: kiểm tra an toàn -> tạo lại DB test (schema + seed + demo-today)
 * -> bật PHP built-in server tạm ở cổng trống -> chạy test -> tắt server, dọn dẹp.
 * Thông tin kết nối MySQL lấy từ .env qua tf_config(); chỉ tên DB được đổi sang DB test.
 * Xem tests/staff/README.md.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
require $root . '/backend/config/database.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/api_cases.php';
require __DIR__ . '/concurrency_cases.php';

$withBrowser = in_array('--browser', $argv, true);
$testDb = getenv('TEST_DB_NAME') ?: 'tableflow_test';
$pollTimeout = 2;

// 1. An toàn: tên DB test phải kết thúc bằng _test và khác DB đang dùng trong .env.
if (!preg_match('/^[A-Za-z0-9_]+_test$/D', $testDb) || $testDb === tf_config('DB_NAME', '')) {
    fwrite(STDERR, "Dừng: TEST_DB_NAME phải kết thúc bằng _test và khác DB_NAME trong .env.\n");
    exit(2);
}

// 2. Tạo lại DB test từ đúng file SQL của repo.
function reset_test_database(string $root, string $testDb): void
{
    $pdo = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', tf_config('DB_HOST'), tf_config('DB_PORT')),
        tf_config('DB_USER'), tf_config('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $isMariaDb = str_contains((string)$pdo->query('SELECT VERSION()')->fetchColumn(), 'MariaDB');
    $pdo->exec("DROP DATABASE IF EXISTS `$testDb`");
    $pdo->exec("CREATE DATABASE `$testDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$testDb`");
    $files = [$isMariaDb ? 'schema-xampp.sql' : 'schema.sql', 'seed.sql', 'demo-today.sql'];
    foreach ($files as $file) {
        $sql = file_get_contents("$root/database/$file");
        // Các file SQL của dự án kết thúc mỗi câu lệnh bằng ';' ở cuối dòng và không có ';' trong dữ liệu.
        foreach (preg_split('/;\s*$/m', $sql) as $statement) {
            $lines = array_filter(preg_split('/\R/', $statement), fn($line) => !str_starts_with(trim($line), '--'));
            $statement = trim(implode("\n", $lines));
            if ($statement === '') continue;
            $result = $pdo->query($statement);
            $result->closeCursor();
        }
    }
    echo "DB test `$testDb` đã tạo lại từ " . implode(' + ', $files) . PHP_EOL;
}

// Bộ đếm rate limit đăng nhập của 127.0.0.1 (cùng công thức với staff_auth.php).
function clear_login_counter(string $root): void
{
    $file = $root . '/cache/staff-login/' . hash('sha256', inet_pton('127.0.0.1'));
    if (is_file($file)) unlink($file);
}

// 3. Bật server tạm: cổng do hệ điều hành cấp, DB_NAME trỏ sang DB test.
function start_test_server(string $root, string $testDb, int $pollTimeout): array
{
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);
    $log = tempnam(sys_get_temp_dir(), 'tf-staff-server-');
    $env = getenv() + [];
    $env['DB_NAME'] = $testDb;
    $env['LONG_POLL_TIMEOUT_SECONDS'] = (string)$pollTimeout;
    $process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$root/public"],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $root, $env);
    if (!is_resource($process)) throw new RuntimeException('Không bật được PHP built-in server');
    $base = "http://127.0.0.1:$port";
    for ($i = 0; $i < 50; $i++) {
        if (@file_get_contents("$base/staff/login.php") !== false) {
            return [$process, $base, $log];
        }
        usleep(200000);
    }
    proc_terminate($process);
    throw new RuntimeException("Server không phản hồi; xem log $log");
}

$exitCode = 1;
$server = null;
$extraServers = [];
try {
    reset_test_database($root, $testDb);
    clear_login_counter($root);
    $server = start_test_server($root, $testDb, $pollTimeout);
    [, $base] = $server;
    echo "Server test: $base (LONG_POLL_TIMEOUT_SECONDS=$pollTimeout)" . PHP_EOL;

    run_staff_api_cases($base, $pollTimeout);

    reset_test_database($root, $testDb);
    clear_login_counter($root);
    run_staff_edge_cases($base, new StaffTestDb($testDb));

    reset_test_database($root, $testDb);
    clear_login_counter($root);
    $extraServers = [start_test_server($root, $testDb, $pollTimeout), start_test_server($root, $testDb, $pollTimeout)];
    run_staff_concurrency_cases([$base, $extraServers[0][1], $extraServers[1][1]], new StaffTestDb($testDb));
    $exitCode = StaffTestReport::$failures ? 1 : 0;

    if ($withBrowser) {
        $python = getenv('PYTHON') ?: (PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3');
        foreach (['browser_e2e.py', 'benchmark_e2e.py'] as $script) {
            // Mỗi script cần dữ liệu demo mới vì script trước đã đổi trạng thái bàn và lượt đặt.
            section("Giao diện trên Chrome headless ($script)");
            reset_test_database($root, $testDb);
            clear_login_counter($root);
            if ($script === 'browser_e2e.py') {
                $db = new StaffTestDb($testDb);
                $html = '<img src=x onerror="window.xss=1">';
                $db->reservation($db->tableId('IN-09'), 'pending', tomorrow('12:00'), tomorrow('13:30'), 2, $html, $html);
            }
            $browser =proc_open([$python, __DIR__ . '/' . $script, $base], [1 => STDOUT, 2 => STDOUT], $pipes, $root,
                getenv() + ['PYTHONIOENCODING' => 'utf-8', 'PHP' => PHP_BINARY]);
            $browserExit = is_resource($browser) ? proc_close($browser) : 1;
            if ($browserExit !== 0) {
                StaffTestReport::$failures[] = $script;
                $exitCode = 1;
            }
        }
    }
} catch (Throwable $error) {
    echo PHP_EOL . 'LỖI CHẠY TEST: ' . $error->getMessage() . PHP_EOL;
    $exitCode = 1;
} finally {
    foreach (array_filter([$server, ...$extraServers]) as [$process, , $log]) {
        proc_terminate($process);
        proc_close($process);
        if ($exitCode === 0) @unlink($log); else echo "Log server: $log" . PHP_EOL;
    }
    clear_login_counter($root);
}

echo PHP_EOL . '== Kết quả API: ' . StaffTestReport::$passed . ' PASS, ' . count(StaffTestReport::$failures) . ' FAIL' . PHP_EOL;
foreach (StaffTestReport::$failures as $name) echo '   - ' . $name . PHP_EOL;
exit($exitCode);
