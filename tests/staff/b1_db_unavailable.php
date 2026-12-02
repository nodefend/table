<?php
declare(strict_types=1);

/*
 * Test B1: database tạm thời không khả dụng phải trả HTTP 503, lỗi cấu hình/SQL vẫn là 500.
 *     php tests/staff/b1_db_unavailable.php
 *
 * Cần DB test đã có dữ liệu (chạy `php tests/staff/run.php` một lần, hoặc nạp schema + seed + demo-today
 * vào DB *_test). Script chỉ ghi vào DB test: tên phải kết thúc bằng _test và khác DB_NAME trong .env.
 * Bốn server PHP tạm: A có DB; B trỏ vào cổng đóng (mất kết nối); C sai mật khẩu; D sai tên DB.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
require $root . '/backend/config/database.php';
require $root . '/backend/helpers/response.php';
require __DIR__ . '/lib.php';

$testDb = getenv('TEST_DB_NAME') ?: 'tableflow_test';
if (!preg_match('/^[A-Za-z0-9_]+_test$/D', $testDb) || $testDb === tf_config('DB_NAME', '')) {
    fwrite(STDERR, "Dừng: TEST_DB_NAME phải kết thúc bằng _test và khác DB_NAME trong .env.\n");
    exit(2);
}

function start_server(string $root, array $override): array
{
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);
    $log = tempnam(sys_get_temp_dir(), 'tf-b1-');
    $process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$root/public"],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $root, $override + getenv());
    $base = "http://127.0.0.1:$port";
    for ($i = 0; $i < 50; $i++) {
        if (@file_get_contents("$base/staff/login.php") !== false) return [$process, $base];
        usleep(200000);
    }
    proc_terminate($process);
    throw new RuntimeException('Server không phản hồi');
}

function closed_port(): int
{
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);
    return $port;
}

function pdo_error(?array $info): PDOException
{
    $e = new PDOException('x');
    $e->errorInfo = $info;
    return $e;
}

$servers = [];
try {
    // ---- 1. Hàm phân loại: mọi dạng errorInfo, kể cả thiếu hoặc không hợp lệ ----
    section('B1-08 api_database_unavailable() với errorInfo bất thường');
    foreach ([2002, 2003, 2006, 2013, 1040] as $code) {
        check("mã $code (int) là không khả dụng", api_database_unavailable(pdo_error(['HY000', $code, 'm'])));
    }
    check('mã dạng chuỗi "2006" vẫn nhận ra', api_database_unavailable(pdo_error(['HY000', '2006', 'm'])));
    foreach ([1045, 1049, 1062, 1146, 1213, 1064, 0] as $code) {
        check("mã $code không phải mất kết nối", !api_database_unavailable(pdo_error(['HY000', $code, 'm'])));
    }
    check('errorInfo = null không lỗi, trả false', !api_database_unavailable(pdo_error(null)));
    check('errorInfo rỗng', !api_database_unavailable(pdo_error([])));
    check('errorInfo thiếu phần tử thứ hai', !api_database_unavailable(pdo_error(['HY000'])));
    check('mã null', !api_database_unavailable(pdo_error(['HY000', null])));
    check('mã không phải số', !api_database_unavailable(pdo_error(['HY000', 'abc'])));
    check('Exception không phải PDOException', !api_database_unavailable(new RuntimeException('Invalid database configuration')));
    check('Error (TypeError) không bị coi là mất DB', !api_database_unavailable(new TypeError('x')));

    $good = start_server($root, ['DB_NAME' => $testDb, 'LONG_POLL_TIMEOUT_SECONDS' => '8']);
    $down = start_server($root, ['DB_NAME' => $testDb, 'DB_PORT' => (string)closed_port()]);
    $badPassword = start_server($root, ['DB_NAME' => $testDb, 'DB_PASSWORD' => 'sai-mat-khau-' . bin2hex(random_bytes(3))]);
    $noDb = start_server($root, ['DB_NAME' => 'tableflow_khong_ton_tai_test']);
    $servers = [$good, $down, $badPassword, $noDb];
    [, $goodUrl] = $good;

    @unlink($root . '/cache/staff-login/' . hash('sha256', inet_pton('127.0.0.1')));
    $admin = new StaffTestClient($goodUrl);
    check('Đăng nhập Admin trên server có DB', $admin->login('admin_demo', 'AdminDemo@123')['status'] === 200);
    $onDown = $admin->on($down[1]);
    $customerDown = new StaffTestClient($down[1]);

    $leaks = fn(array $r) => array_values(array_filter(
        ['SQLSTATE', 'PDO', 'mysql', 'mariadb', '127.0.0.1', 'Stack trace', '.php', 'tableflow_', 'bench', 'password'],
        fn($needle) => stripos(json_encode($r['json'], JSON_UNESCAPED_UNICODE) ?: '', $needle) !== false));

    $query = ['start_at' => '2030-01-01T18:00:00+07:00', 'party_size' => 2];
    $reads = [
        'customer/branches' => [$customerDown, 'api/customer/branches.php', []],
        'customer/areas' => [$customerDown, 'api/customer/areas.php', ['branch_id' => 1]],
        'customer/tables' => [$customerDown, 'api/customer/tables.php', ['branch_id' => 1]],
        'customer/menu' => [$customerDown, 'api/customer/menu.php', []],
        'customer/menu-filters' => [$customerDown, 'api/customer/menu-filters.php', []],
        'customer/availability' => [$customerDown, 'api/customer/availability.php', ['branch_id' => 1] + $query],
        'customer/alternatives' => [$customerDown, 'api/customer/alternatives.php', ['branch_id' => 1] + $query],
        'staff/branches' => [$onDown, 'api/staff/branches.php', []],
        'staff/dashboard' => [$onDown, 'api/staff/dashboard.php', ['branch_id' => 1]],
        'staff/tables' => [$onDown, 'api/staff/tables.php', ['branch_id' => 1]],
        'staff/reservations' => [$onDown, 'api/staff/reservations.php', ['branch_id' => 1]],
        'staff/orders' => [$onDown, 'api/staff/orders.php', ['branch_id' => 1]],
        'staff/menu' => [$onDown, 'api/staff/menu.php', []],
        'staff/table-events bootstrap' => [$onDown, 'api/staff/table-events.php', ['branch_id' => 1, 'bootstrap' => 1]],
        'staff/table-events long polling' => [$onDown, 'api/staff/table-events.php', ['branch_id' => 1, 'since_id' => 0]],
    ];

    section('B1-01/B1-09/B1-10 DB không khả dụng: 503, JSON đúng, Retry-After, không rò thông tin');
    foreach ($reads as $name => [$client, $path, $q]) {
        $r = $client->get($path, $q);
        check("GET $name -> 503 SERVICE_UNAVAILABLE",
            $r['status'] === 503 && ($r['json']['error']['code'] ?? '') === 'SERVICE_UNAVAILABLE'
            && ($r['json']['success'] ?? null) === false, ['status' => $r['status'], 'body' => $r['json']]);
        check("GET $name có Retry-After: 5 và không rò thông tin", ($r['headers']['retry-after'] ?? '') === '5' && !$leaks($r),
            ['retry' => $r['headers']['retry-after'] ?? null, 'ro' => $leaks($r)]);
    }
    $r = $customerDown->request('POST', 'api/customer/reservations.php', [], ['branch_id' => 1, 'table_id' => 1,
        'customer_name' => 'Test', 'phone' => '0901234567', 'party_size' => 2, 'start_at' => '2030-01-01T18:00:00+07:00']);
    expect_status('POST customer/reservations -> 503', $r, 503, 'SERVICE_UNAVAILABLE');
    expect_status('POST customer/reservation-lookup -> 503', $customerDown->request('POST', 'api/customer/reservation-lookup.php', [],
        ['reservation_code' => 'TF-X', 'phone' => '0901234567']), 503, 'SERVICE_UNAVAILABLE');
    expect_status('POST staff/login -> 503', (new StaffTestClient($down[1]))->login('staff_demo', 'StaffDemo@123'), 503, 'SERVICE_UNAVAILABLE');

    section('B1-13 Ghi dữ liệu khi mất kết nối: 503 và không có gì được ghi');
    $tableId = (int)$admin->get('api/staff/tables.php', ['branch_id' => 1])['json']['data'][0]['id'];
    $before = $admin->get('api/staff/tables.php', ['branch_id' => 1])['json']['data'][0]['physical_status'];
    $eventBefore = (int)$admin->get('api/staff/table-events.php', ['branch_id' => 1, 'bootstrap' => 1])['json']['data']['next_since_id'];
    $write = $onDown->write('PATCH', 'api/staff/tables.php', ['branch_id' => 1, 'id' => $tableId],
        ['physical_status' => $before === 'available' ? 'out_of_service' : 'available']);
    expect_status('PATCH tables khi DB mất kết nối -> 503', $write, 503, 'SERVICE_UNAVAILABLE');
    $after = $admin->get('api/staff/tables.php', ['branch_id' => 1])['json']['data'][0]['physical_status'];
    $eventAfter = (int)$admin->get('api/staff/table-events.php', ['branch_id' => 1, 'bootstrap' => 1])['json']['data']['next_since_id'];
    check('Trạng thái bàn và event không đổi', $after === $before && $eventAfter === $eventBefore, [$before, $after, $eventBefore, $eventAfter]);

    section('B1-02/B1-03 Mất kết nối giữa chừng (KILL kết nối của request Long Polling)');
    $cursor = $eventAfter;
    $start = microtime(true);
    $multi = curl_multi_init();
    $handle = $admin->prepare('GET', 'api/staff/table-events.php', ['branch_id' => 1, 'since_id' => $cursor]);
    curl_multi_add_handle($multi, $handle);
    $killed = 0;
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.1);
        if (!$killed && microtime(true) - $start > 1.5) {
            $pdo = new PDO(sprintf('mysql:host=%s;port=%s', tf_config('DB_HOST'), tf_config('DB_PORT')), tf_config('DB_USER'), tf_config('DB_PASSWORD'));
            $stmt = $pdo->prepare('SELECT id FROM information_schema.processlist WHERE db = ? AND id <> CONNECTION_ID()');
            $stmt->execute([$testDb]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) { $pdo->exec('KILL ' . (int)$id); $killed++; }
        }
    } while ($running);
    $r = $admin->response(curl_multi_getcontent($handle));
    curl_multi_remove_handle($multi, $handle);
    curl_multi_close($multi);
    check('Đã KILL ít nhất một kết nối đang chờ', $killed > 0, $killed);
    check('Long Polling bị ngắt giữa chừng -> 503 + Retry-After, không rò thông tin',
        $r['status'] === 503 && ($r['json']['error']['code'] ?? '') === 'SERVICE_UNAVAILABLE'
        && ($r['headers']['retry-after'] ?? '') === '5' && !$leaks($r), ['status' => $r['status'], 'body' => $r['json']]);
    $again = $admin->get('api/staff/table-events.php', ['branch_id' => 1, 'bootstrap' => 1]);
    expect_status('B1-04 Sau khi DB hoạt động lại, cùng server trả 200', $again, 200);

    section('B1-06/B1-07 Sai mật khẩu hoặc sai tên DB là lỗi cấu hình: vẫn 500');
    foreach (['sai mật khẩu (1045)' => $badPassword, 'DB không tồn tại (1049)' => $noDb] as $label => [, $url]) {
        $c = new StaffTestClient($url);
        $r = $c->get('api/customer/branches.php');
        check("customer/branches khi $label -> 500 INTERNAL_ERROR, không Retry-After",
            $r['status'] === 500 && ($r['json']['error']['code'] ?? '') === 'INTERNAL_ERROR' && !isset($r['headers']['retry-after']) && !$leaks($r),
            ['status' => $r['status'], 'body' => $r['json'], 'ro' => $leaks($r)]);
        $r = $admin->on($url)->get('api/staff/tables.php', ['branch_id' => 1]);
        check("staff/tables khi $label -> 500", $r['status'] === 500, $r['status']);
    }

    section('B1-11 Lỗi nghiệp vụ không bị đổi mã');
    $anon = new StaffTestClient($goodUrl);
    expect_status('401 chưa đăng nhập', $anon->get('api/staff/tables.php', ['branch_id' => 1]), 401);
    $hcm02 = new StaffTestClient($goodUrl);
    $hcm02->login('staff_hcm02', 'StaffDemo@123');
    expect_status('403 nhân viên chi nhánh khác', $hcm02->get('api/staff/tables.php', ['branch_id' => 1]), 403);
    expect_status('422 tham số lạ', $admin->get('api/staff/tables.php', ['branch_id' => 1, 'x' => 1]), 422);
    expect_status('403 chi nhánh không khả dụng', $admin->get('api/staff/tables.php', ['branch_id' => 999999]), 403);
    expect_status('404 lọc theo bàn không tồn tại', $admin->get('api/staff/reservations.php', ['branch_id' => 1, 'table_id' => 999999]), 404);
    expect_status('405 sai method', $admin->request('PUT', 'api/staff/tables.php', ['branch_id' => 1], []), 405);
    $payload = ['branch_id' => 1, 'table_id' => $tableId, 'customer_name' => 'Kiem Tra B1', 'phone' => '0901234567',
        'party_size' => 2, 'start_at' => '2030-01-01T18:00:00+07:00'];
    $c = new StaffTestClient($goodUrl);
    expect_status('Đặt bàn hợp lệ -> 201', $c->request('POST', 'api/customer/reservations.php', [], $payload), 201);
    expect_status('409 đặt trùng lịch', $c->request('POST', 'api/customer/reservations.php', [], $payload), 409);
} finally {
    foreach ($servers as [$process]) if (is_resource($process)) proc_terminate($process);
}

echo PHP_EOL . StaffTestReport::$passed . ' PASS, ' . count(StaffTestReport::$failures) . ' FAIL' . PHP_EOL;
if (StaffTestReport::$failures) {
    echo 'FAIL: ' . implode('; ', StaffTestReport::$failures) . PHP_EOL;
    exit(1);
}
