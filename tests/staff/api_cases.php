<?php
declare(strict_types=1);

// Các case API Staff theo BUSINESS_RULES §7 và API_CONTRACT §4–5.
// Chạy theo thứ tự vì các bước sau dùng trạng thái do bước trước tạo ra.
// Dữ liệu đầu vào: schema + seed.sql + demo-today.sql trên DB test vừa tạo lại.

function staff_table_id(StaffTestClient $client, string $tableNumber, array $query = []): int
{
    foreach ($client->get('api/staff/tables.php', $query)['json']['data'] ?? [] as $table) {
        if ($table['table_number'] === $tableNumber) return $table['id'];
    }
    throw new RuntimeException("Không tìm thấy bàn $tableNumber");
}

function staff_table_status(StaffTestClient $client, int $tableId): ?string
{
    foreach ($client->get('api/staff/tables.php')['json']['data'] ?? [] as $table) {
        if ($table['id'] === $tableId) return $table['physical_status'];
    }
    return null;
}

/** Lượt đặt do demo-today.sql tạo, nhận diện bằng hậu tố mã (VIP, IN, OUT). */
function staff_demo_reservation(StaffTestClient $client, string $suffix): array
{
    foreach ($client->get('api/staff/reservations.php')['json']['data'] ?? [] as $row) {
        if (str_starts_with($row['reservation_code'], 'DEMO-T') && str_ends_with($row['reservation_code'], '-' . $suffix)) {
            return $row;
        }
    }
    throw new RuntimeException("Không tìm thấy lượt demo -$suffix; demo-today.sql đã chạy chưa?");
}

function staff_poll(StaffTestClient $client, array $query): array
{
    return $client->get('api/staff/table-events.php', $query);
}

function run_staff_api_cases(string $base, int $pollTimeout): void
{
    $staff = new StaffTestClient($base);   // staff_demo, HCM01
    $other = new StaffTestClient($base);   // staff_hcm02, HCM02
    $admin = new StaffTestClient($base);   // admin_demo
    $guest = new StaffTestClient($base);   // chưa đăng nhập

    section('Trang HTML Staff');
    $page = $guest->get('staff/dashboard.php');
    check('Chưa đăng nhập mở dashboard.php → 302 về login.php',
        $page['status'] === 302 && ($page['headers']['location'] ?? '') === 'login.php', $page['status']);
    $page = $guest->get('staff/login.php');
    check('login.php có header chống clickjacking',
        $page['status'] === 200 && ($page['headers']['x-frame-options'] ?? '') === 'DENY'
        && str_contains($page['headers']['content-security-policy'] ?? '', "frame-ancestors 'none'"));

    section('Xác thực');
    expect_status('API khi chưa đăng nhập → 401', $guest->get('api/staff/dashboard.php'), 401, 'UNAUTHENTICATED');
    expect_status('Sai mật khẩu → 401 lỗi chung', $guest->login('staff_demo', 'sai-mat-khau'), 401, 'INVALID_CREDENTIALS');
    expect_status('Tài khoản không tồn tại → cùng 401 lỗi chung', $guest->login('khong_ton_tai', 'x'), 401, 'INVALID_CREDENTIALS');
    expect_status('Login thiếu Origin → 403', (new StaffTestClient($base))->login('staff_demo', 'StaffDemo@123', ''), 403, 'FORBIDDEN');
    expect_status('Login từ Origin lạ → 403', (new StaffTestClient($base))->login('staff_demo', 'StaffDemo@123', 'http://evil.example'), 403, 'FORBIDDEN');
    $login = $staff->login('staff_demo', 'StaffDemo@123');
    expect_status('staff_demo đăng nhập', $login, 200);
    check('  trả user HCM01 (branch_id=1) và CSRF 64 ký tự hex',
        ($login['json']['data']['user']['branch_id'] ?? null) === 1 && preg_match('/^[0-9a-f]{64}$/', $staff->csrf) === 1);
    check('  không trả password_hash', !str_contains(json_encode($login['json']), 'password'));
    expect_status('staff_hcm02 đăng nhập', $other->login('staff_hcm02', 'StaffDemo@123'), 200);
    expect_status('admin_demo đăng nhập', $admin->login('admin_demo', 'AdminDemo@123'), 200);

    section('Phạm vi chi nhánh');
    check('Staff chỉ thấy 1 chi nhánh của mình', count($staff->get('api/staff/branches.php')['json']['data'] ?? []) === 1);
    check('Admin thấy 10 chi nhánh', count($admin->get('api/staff/branches.php')['json']['data'] ?? []) === 10);
    $dash = $staff->get('api/staff/dashboard.php');
    check('Dashboard đúng cấu trúc DashboardSnapshot, 29 bàn HCM01',
        $dash['status'] === 200 && array_sum($dash['json']['data']['table_counts'] ?? []) === 29
        && isset($dash['json']['data']['reservation_counts']['pending'], $dash['json']['data']['open_order_count']), $dash['json']);
    expect_status('Staff HCM01 xin branch_id=2 → 403', $staff->get('api/staff/dashboard.php', ['branch_id' => 2]), 403, 'FORBIDDEN');
    expect_status('Admin thiếu branch_id → 422', $admin->get('api/staff/dashboard.php'), 422, 'VALIDATION_ERROR');
    expect_status('Admin với branch_id=1 → 200', $admin->get('api/staff/dashboard.php', ['branch_id' => 1]), 200);
    $hcm02Table = staff_table_id($admin, 'OUT-02', ['branch_id' => 2]);
    expect_status('Staff HCM01 PATCH bàn của HCM02 → 403',
        $staff->write('PATCH', 'api/staff/tables.php', ['id' => $hcm02Table], ['physical_status' => 'out_of_service']), 403, 'FORBIDDEN');
    expect_status('Staff HCM01 lọc đơn theo bàn HCM02 → 403',
        $staff->get('api/staff/orders.php', ['table_id' => $hcm02Table]), 403, 'FORBIDDEN');

    section('Tham số query (B3)');
    expect_status('dashboard ?foo=1 → 422', $staff->get('api/staff/dashboard.php', ['foo' => 1]), 422, 'VALIDATION_ERROR');
    expect_status('branches ?branch_id=1 → 422', $staff->get('api/staff/branches.php', ['branch_id' => 1]), 422, 'VALIDATION_ERROR');
    expect_status('menu ?branch_id=1 → 422', $staff->get('api/staff/menu.php', ['branch_id' => 1]), 422, 'VALIDATION_ERROR');
    expect_status('orders GET ?id=1 → 422', $staff->get('api/staff/orders.php', ['id' => 1]), 422, 'VALIDATION_ERROR');
    expect_status('table-events ?debug=1 → 422', staff_poll($staff, ['bootstrap' => 1, 'debug' => 1]), 422, 'VALIDATION_ERROR');
    expect_status('orders ?table_id=999999 → 404', $staff->get('api/staff/orders.php', ['table_id' => 999999]), 404, 'NOT_FOUND');
    expect_status('orders PATCH thiếu id → 422', $staff->write('PATCH', 'api/staff/orders.php', [], ['status' => 'completed']), 422, 'VALIDATION_ERROR');

    section('CSRF');
    $out02 = staff_table_id($staff, 'OUT-02');
    expect_status('PATCH không có X-CSRF-Token → 403',
        $staff->request('PATCH', 'api/staff/tables.php', ['id' => $out02], ['physical_status' => 'out_of_service']), 403, 'CSRF_INVALID');
    expect_status('PATCH với token sai → 403',
        $staff->request('PATCH', 'api/staff/tables.php', ['id' => $out02], ['physical_status' => 'out_of_service'],
            ['X-CSRF-Token' => str_repeat('0', 64)]), 403, 'CSRF_INVALID');

    section('Long Polling');
    $boot = staff_poll($staff, ['bootstrap' => 1]);
    $cursor = $boot['json']['data']['next_since_id'] ?? null;
    check('Bootstrap trả cursor, không trả event',
        $boot['status'] === 200 && is_int($cursor) && ($boot['json']['data']['events'] ?? null) === [], $boot['json']);
    $otherCursor = staff_poll($other, ['bootstrap' => 1])['json']['data']['next_since_id'] ?? 0;
    $idle = staff_poll($staff, ['since_id' => $cursor]);
    check("Không có event: server giữ request ~{$pollTimeout}s rồi trả rỗng",
        $idle['status'] === 200 && $idle['json']['data']['events'] === [] && $idle['ms'] >= ($pollTimeout - 0.5) * 1000,
        ['ms' => round($idle['ms']), 'body' => $idle['json']]);
    expect_status('since_id vượt high-water mark → 422', staff_poll($staff, ['since_id' => $cursor + 1000]), 422, 'VALIDATION_ERROR');
    expect_status('HCM02 xin event của branch 1 → 403', staff_poll($other, ['branch_id' => 1, 'bootstrap' => 1]), 403, 'FORBIDDEN');

    section('Trạng thái bàn');
    expect_status('OUT-02 available → out_of_service',
        $staff->write('PATCH', 'api/staff/tables.php', ['id' => $out02], ['physical_status' => 'out_of_service']), 200);
    expect_status('OUT-02 out_of_service → available',
        $staff->write('PATCH', 'api/staff/tables.php', ['id' => $out02], ['physical_status' => 'available']), 200);
    $out01 = staff_table_id($staff, 'OUT-01');
    expect_status('OUT-01 còn lượt đặt pending (seed) → 409',
        $staff->write('PATCH', 'api/staff/tables.php', ['id' => $out01], ['physical_status' => 'out_of_service']),
        409, 'TABLE_HAS_ACTIVE_RESERVATIONS');
    expect_status('available → occupied trực tiếp → 409',
        $staff->write('PATCH', 'api/staff/tables.php', ['id' => $out02], ['physical_status' => 'occupied']), 409, 'INVALID_STATE_TRANSITION');

    section('Lượt đặt');
    expect_status('DEMO-01 pending → confirmed',
        $staff->write('PATCH', 'api/staff/reservations.php', ['id' => 1], ['status' => 'confirmed']), 200);
    expect_status('confirmed → completed (bỏ qua check-in) → 409',
        $staff->write('PATCH', 'api/staff/reservations.php', ['id' => 1], ['status' => 'completed']), 409, 'INVALID_STATE_TRANSITION');
    expect_status('Staff HCM02 sửa lượt đặt của HCM01 → 403',
        $other->write('PATCH', 'api/staff/reservations.php', ['id' => 1], ['status' => 'cancelled']), 403, 'FORBIDDEN');
    $confirmed = $staff->get('api/staff/reservations.php', ['status' => 'confirmed'])['json']['data'] ?? [];
    check('Lọc ?status=confirmed chỉ trả lượt confirmed',
        $confirmed !== [] && array_unique(array_column($confirmed, 'status')) === ['confirmed']);

    $vip = staff_demo_reservation($staff, 'VIP');
    $indoor = staff_demo_reservation($staff, 'IN');
    $outdoor = staff_demo_reservation($staff, 'OUT');
    expect_status('Check-in lượt VIP trong khung giờ',
        $staff->write('PATCH', 'api/staff/reservations.php', ['id' => $vip['id']], ['status' => 'checked_in']), 200);
    check('  bàn VIP chuyển sang occupied', staff_table_status($staff, $vip['table_id']) === 'occupied');
    expect_status('Bàn occupied → available trực tiếp → 409',
        $staff->write('PATCH', 'api/staff/tables.php', ['id' => $vip['table_id']], ['physical_status' => 'available']),
        409, 'INVALID_STATE_TRANSITION');

    section('Đơn gọi món và phụ phí VIP');
    $orderBody = ['table_id' => $vip['table_id'], 'reservation_id' => $vip['id'], 'items' => [['menu_item_id' => 1, 'quantity' => 2]]];
    expect_status('Gửi unit_price từ client → 422', $staff->write('POST', 'api/staff/orders.php', [],
        ['table_id' => $vip['table_id'], 'reservation_id' => $vip['id'], 'items' => [['menu_item_id' => 1, 'quantity' => 2, 'unit_price' => 1]]]),
        422, 'VALIDATION_ERROR');
    expect_status('Gửi total_amount từ client → 422', $staff->write('POST', 'api/staff/orders.php', [], $orderBody + ['total_amount' => 1]),
        422, 'VALIDATION_ERROR');
    expect_status('Món lặp trong một đơn → 422', $staff->write('POST', 'api/staff/orders.php', [],
        ['table_id' => $vip['table_id'], 'reservation_id' => $vip['id'], 'items' => [['menu_item_id' => 1, 'quantity' => 1], ['menu_item_id' => 1, 'quantity' => 1]]]),
        422, 'VALIDATION_ERROR');
    expect_status('Số lượng 0 → 422', $staff->write('POST', 'api/staff/orders.php', [],
        ['table_id' => $vip['table_id'], 'reservation_id' => $vip['id'], 'items' => [['menu_item_id' => 1, 'quantity' => 0]]]),
        422, 'VALIDATION_ERROR');
    expect_status('Tạo đơn cho lượt chưa check-in → 409', $staff->write('POST', 'api/staff/orders.php', [],
        ['table_id' => $outdoor['table_id'], 'reservation_id' => $outdoor['id'], 'items' => [['menu_item_id' => 1, 'quantity' => 1]]]),
        409, 'INVALID_STATE_TRANSITION');

    $vipOrder = $staff->write('POST', 'api/staff/orders.php', [], $orderBody);
    $o = $vipOrder['json']['data'] ?? [];
    expect_status('Tạo đơn bàn VIP (Gỏi cuốn × 2)', $vipOrder, 201);
    check('  VIP: subtotal 90000, rate 5, fee 4500, total 94500 (API_CONTRACT §4)',
        [$o['subtotal_amount'] ?? null, $o['vip_rate'] ?? null, $o['vip_fee'] ?? null, $o['total_amount'] ?? null] === [90000, 5, 4500, 94500], $o);
    check('  giá chụp từ DB vào unit_price', ($o['items'][0]['unit_price'] ?? null) === 45000);

    expect_status('Check-in lượt indoor', $staff->write('PATCH', 'api/staff/reservations.php', ['id' => $indoor['id']], ['status' => 'checked_in']), 200);
    $normal = $staff->write('POST', 'api/staff/orders.php', [],
        ['table_id' => $indoor['table_id'], 'reservation_id' => $indoor['id'], 'items' => [['menu_item_id' => 1, 'quantity' => 2]]]);
    $n = $normal['json']['data'] ?? [];
    check('Bàn thường: rate 0, fee 0, total = subtotal 90000',
        $normal['status'] === 201 && [$n['vip_rate'] ?? null, $n['vip_fee'] ?? null, $n['total_amount'] ?? null] === [0, 0, 90000], $n);

    expect_status('Hoàn thành lượt VIP khi còn đơn mở → 409',
        $staff->write('PATCH', 'api/staff/reservations.php', ['id' => $vip['id']], ['status' => 'completed']), 409, 'ORDER_STILL_OPEN');
    expect_status('Hoàn thành đơn VIP', $staff->write('PATCH', 'api/staff/orders.php', ['id' => $o['id']], ['status' => 'completed']), 200);
    expect_status('Đơn đã hoàn thành không đổi được nữa → 409',
        $staff->write('PATCH', 'api/staff/orders.php', ['id' => $o['id']], ['status' => 'cancelled']), 409, 'INVALID_STATE_TRANSITION');
    expect_status('Hoàn thành lượt VIP', $staff->write('PATCH', 'api/staff/reservations.php', ['id' => $vip['id']], ['status' => 'completed']), 200);
    check('  bàn VIP chuyển sang cleaning', staff_table_status($staff, $vip['table_id']) === 'cleaning');
    expect_status('Dọn xong cleaning → available',
        $staff->write('PATCH', 'api/staff/tables.php', ['id' => $vip['table_id']], ['physical_status' => 'available']), 200);
    $open = $staff->get('api/staff/orders.php', ['status' => 'open'])['json']['data'] ?? [];
    check('Lọc ?status=open chỉ còn đơn indoor', array_column($open, 'id') === [$n['id'] ?? -1], array_column($open, 'id'));
    check('Dashboard đếm 1 đơn đang mở', ($staff->get('api/staff/dashboard.php')['json']['data']['open_order_count'] ?? null) === 1);

    section('Thực đơn chung');
    expect_status('Staff sửa thực đơn → 403', $staff->write('PATCH', 'api/staff/menu.php', ['id' => 1], ['is_available' => true]), 403, 'FORBIDDEN');
    expect_status('Admin sửa thực đơn → 200', $admin->write('PATCH', 'api/staff/menu.php', ['id' => 1], ['is_available' => true]), 200);
    expect_status('Admin đặt giá âm → 422', $admin->write('PATCH', 'api/staff/menu.php', ['id' => 1], ['price' => -1]), 422, 'VALIDATION_ERROR');
    expect_status('Admin đặt image_url javascript: → 422',
        $admin->write('PATCH', 'api/staff/menu.php', ['id' => 1], ['image_url' => 'javascript:alert(1)']), 422, 'VALIDATION_ERROR');

    section('Sự kiện sau các thao tác ghi');
    $batch = staff_poll($staff, ['since_id' => $cursor])['json']['data'] ?? [];
    $events = $batch['events'] ?? [];
    $ids = array_column($events, 'id');
    $types = array_unique(array_column($events, 'event_type'));
    check('HCM01 nhận event theo ID tăng dần, next_since_id = ID cuối',
        $ids !== [] && $ids === array_values(array_unique($ids)) && $ids === (function ($a) { sort($a); return $a; })($ids)
        && ($batch['next_since_id'] ?? null) === end($ids));
    check('  chỉ gồm branch 1 hoặc menu.updated (branch null)',
        array_diff(array_unique(array_map(fn($e) => $e['branch_id'] ?? 'null', $events)), [1, 'null']) === []);
    foreach (['reservation.updated', 'table.status_changed', 'order.created', 'order.updated', 'menu.updated'] as $type) {
        check("  có $type", in_array($type, $types, true));
    }
    $payloadKeys = array_unique(array_merge(...array_map(fn($e) => array_keys((array)$e['payload']), $events)));
    check('  payload không chứa PII (chỉ *_id và trạng thái)',
        array_diff($payloadKeys, ['table_id', 'reservation_id', 'menu_item_id', 'status', 'physical_status']) === [], $payloadKeys);
    $otherEvents = staff_poll($other, ['since_id' => $otherCursor])['json']['data']['events'] ?? [];
    check('HCM02 chỉ nhận menu.updated, không nhận event HCM01',
        $otherEvents !== [] && array_unique(array_column($otherEvents, 'event_type')) === ['menu.updated'],
        array_column($otherEvents, 'event_type'));

    section('Đăng xuất');
    // Contract yêu cầu body là object {}; mảng PHP rỗng [] sẽ thành JSON [] và bị từ chối 400.
    expect_status('Logout không có CSRF → 403', $staff->request('POST', 'api/staff/logout.php', [], (object)[]), 403, 'CSRF_INVALID');
    expect_status('Logout body [] (không phải object) → 400', $staff->write('POST', 'api/staff/logout.php', [], []), 400, 'INVALID_JSON');
    expect_status('Logout có CSRF → 200', $staff->write('POST', 'api/staff/logout.php', [], (object)[]), 200);
    expect_status('Sau logout gọi API → 401', $staff->get('api/staff/dashboard.php'), 401, 'UNAUTHENTICATED');

    // Để cuối vì sẽ khóa đăng nhập từ 127.0.0.1 trong 5 phút; run.php dọn bộ đếm sau khi chạy.
    section('Giới hạn đăng nhập');
    $guest->login('staff_demo', 'StaffDemo@123');
    $statuses = [];
    for ($i = 0; $i < 12; $i++) {
        $statuses[] = $guest->login('staff_demo', 'sai-mat-khau')['status'];
    }
    $first429 = array_search(429, $statuses, true);
    check('Đăng nhập đúng không bị tính; tổng 10 lần sai thì lần sau bị 429',
        $first429 === 8, $statuses);   // trước đó đã có 2 lần sai ở mục Xác thực
    $limited = $guest->login('staff_demo', 'StaffDemo@123');
    expect_status('Khi đang bị khóa, mật khẩu đúng cũng nhận 429 + Retry-After', $limited, 429, 'RATE_LIMITED');
    check('  có header Retry-After', ctype_digit($limited['headers']['retry-after'] ?? ''));
}

// ---- Trường hợp biên (chạy trên DB test vừa tạo lại) ---------------------------------------------

function run_staff_edge_cases(string $base, StaffTestDb $db): void
{
    $staff = new StaffTestClient($base);
    $other = new StaffTestClient($base);
    $admin = new StaffTestClient($base);
    $staff->login('staff_demo', 'StaffDemo@123');
    $other->login('staff_hcm02', 'StaffDemo@123');
    $admin->login('admin_demo', 'AdminDemo@123');

    staff_edge_http($base, $staff, $db);
    staff_edge_session($base, $admin, $db);
    staff_edge_injection($base, $staff, $admin, $db);
    staff_edge_reservations($staff, $db);
    staff_edge_dates($staff, $db);
    staff_edge_tables($staff, $db);
    staff_edge_menu($staff, $admin, $db);
    staff_edge_orders($staff, $admin, $db);
    staff_edge_rollback($staff, $admin, $db);
    staff_edge_event_pages($staff, $other, $db);
}

/** Giờ Việt Nam ngày mai, luôn nằm trong giờ mở cửa 10:00–22:00 dù test chạy lúc nào. */
function tomorrow(string $time): DateTimeImmutable
{
    return new DateTimeImmutable("tomorrow $time", new DateTimeZone('Asia/Ho_Chi_Minh'));
}

function staff_edge_http(string $base, StaffTestClient $staff, StaffTestDb $db): void
{
    section('HTTP method và body JSON');
    $methods = ['login' => 'POST', 'logout' => 'POST', 'branches' => 'GET', 'dashboard' => 'GET', 'tables' => 'GET, PATCH',
        'reservations' => 'GET, PATCH', 'menu' => 'GET, POST, PATCH', 'orders' => 'GET, POST, PATCH', 'table-events' => 'GET'];
    foreach ($methods as $endpoint => $allow) {
        $response = $staff->request('DELETE', "api/staff/$endpoint.php");
        check("DELETE $endpoint.php → 405, Allow: $allow", $response['status'] === 405
            && ($response['json']['error']['code'] ?? '') === 'METHOD_NOT_ALLOWED' && ($response['headers']['allow'] ?? '') === $allow, $response);
    }
    $id = $db->tableId('OUT-02');
    $send = fn(string $raw, array $headers = []) => $staff->request('PATCH', 'api/staff/tables.php', ['id' => $id], null,
        ['X-CSRF-Token' => $staff->csrf] + $headers, $raw);
    expect_status('JSON sai cú pháp → 400', $send('{"physical_status":'), 400, 'INVALID_JSON');
    expect_status('Body rỗng → 400', $send(''), 400, 'INVALID_JSON');
    expect_status('Body là chuỗi JSON → 400', $send('"available"'), 400, 'INVALID_JSON');
    expect_status('Content-Type text/plain → 400', $send('{"physical_status":"out_of_service"}', ['Content-Type' => 'text/plain']), 400, 'INVALID_REQUEST');
    expect_status('Body lớn hơn 64 KB → 400', $send(json_encode(['physical_status' => str_repeat('a', 70000)])), 400, 'INVALID_REQUEST');
    expect_status('Trường lạ trong body → 422', $send('{"physical_status":"out_of_service","branch_id":2}'), 422, 'VALIDATION_ERROR');
    expect_status('Giá trị null → 422', $send('{"physical_status":null}'), 422, 'VALIDATION_ERROR');
    expect_status('Tham số query dạng mảng → 422', $staff->get('api/staff/reservations.php', ['status' => ['pending']]), 422, 'VALIDATION_ERROR');
    expect_status('ID âm → 422', $staff->write('PATCH', 'api/staff/tables.php', ['id' => -1], ['physical_status' => 'available']), 422, 'VALIDATION_ERROR');
    expect_status('Bàn không tồn tại → 404', $staff->write('PATCH', 'api/staff/tables.php', ['id' => 999999], ['physical_status' => 'available']), 404, 'NOT_FOUND');
    check('Các request sai ở trên không đổi dữ liệu', $db->tableStatus($id) === 'available');
    $response = $staff->get('api/staff/tables.php');
    check('Response động có Cache-Control: no-store và nosniff', ($response['headers']['cache-control'] ?? '') === 'no-store'
        && ($response['headers']['x-content-type-options'] ?? '') === 'nosniff', $response['headers']);
}

function staff_edge_session(string $base, StaffTestClient $admin, StaffTestDb $db): void
{
    section('Phiên đăng nhập');
    $client = new StaffTestClient($base);
    $login = $client->login('staff_hn01', 'StaffDemo@123');
    $cookie = $login['headers']['set-cookie'] ?? '';
    check('Cookie phiên có HttpOnly và SameSite=Lax', stripos($cookie, 'HttpOnly') !== false && stripos($cookie, 'SameSite=Lax') !== false, $cookie);
    $before = $client->cookies();
    $oldToken = $client->csrf;
    $client->login('staff_hn01', 'StaffDemo@123');
    check('Đăng nhập lại đổi session ID và CSRF token', $client->cookies() !== $before && $client->csrf !== $oldToken);
    expect_status('CSRF token của lần đăng nhập trước bị từ chối', $client->request('POST', 'api/staff/logout.php', [], null,
        ['X-CSRF-Token' => $oldToken]), 403, 'CSRF_INVALID');
    foreach (['rỗng' => '', 'dài hơn 72 byte' => str_repeat('a', 73), 'có byte NUL' => "a\0b"] as $label => $password) {
        expect_status("Mật khẩu $label → 422", (new StaffTestClient($base))->login('staff_hn01', $password), 422, 'VALIDATION_ERROR');
    }

    $db->run("UPDATE users SET is_active = 0 WHERE username = 'staff_hn01'");
    expect_status('Khóa tài khoản giữa phiên → 401', $client->get('api/staff/dashboard.php'), 401, 'UNAUTHENTICATED');
    expect_status('Tài khoản bị khóa không đăng nhập được, lỗi chung', $client->login('staff_hn01', 'StaffDemo@123'), 401, 'INVALID_CREDENTIALS');
    $db->run("UPDATE users SET is_active = 1 WHERE username = 'staff_hn01'");

    $client->login('staff_hn01', 'StaffDemo@123');
    $db->run('UPDATE branches SET is_active = 0 WHERE id = 3');
    expect_status('Chi nhánh ngừng hoạt động: Staff → 401', $client->get('api/staff/dashboard.php'), 401, 'UNAUTHENTICATED');
    expect_status('Chi nhánh ngừng hoạt động: Admin → 403', $admin->get('api/staff/dashboard.php', ['branch_id' => 3]), 403, 'FORBIDDEN');
    $db->run('UPDATE branches SET is_active = 1 WHERE id = 3');

    $client->login('staff_hn01', 'StaffDemo@123');
    $db->run("UPDATE users SET branch_id = 4 WHERE username = 'staff_hn01'");
    expect_status('Chuyển chi nhánh giữa phiên: chi nhánh cũ → 403', $client->get('api/staff/tables.php', ['branch_id' => 3]), 403, 'FORBIDDEN');
    check('  không truyền branch_id thì dùng chi nhánh mới', ($client->get('api/staff/dashboard.php')['json']['data']['branch_id'] ?? 0) === 4);
    $db->run("UPDATE users SET branch_id = 3 WHERE username = 'staff_hn01'");
}

function staff_edge_injection(string $base, StaffTestClient $staff, StaffTestClient $admin, StaffTestDb $db): void
{
    section('SQL Injection và dữ liệu HTML');
    foreach (["' OR '1'='1", "staff_demo' -- ", "staff_demo'/*"] as $username) {
        expect_status("Đăng nhập với username $username → 401", (new StaffTestClient($base))->login($username, 'StaffDemo@123'), 401, 'INVALID_CREDENTIALS');
    }
    $all = count($staff->get('api/staff/menu.php')['json']['data'] ?? []);
    foreach (["' OR '1'='1", "%' OR 1=1 -- ", "'; DROP TABLE orders; -- ", '%', '_', '!'] as $term) {
        $found = $staff->get('api/staff/menu.php', ['q' => $term]);
        check("Tìm món q=$term → 200 và không có món nào", $found['status'] === 200 && $found['json']['data'] === [], count($found['json']['data'] ?? []));
    }
    foreach (['tables' => 'area_id', 'orders' => 'reservation_id', 'reservations' => 'table_id'] as $endpoint => $field) {
        expect_status("$endpoint ?$field=1 OR 1=1 → 422", $staff->get("api/staff/$endpoint.php", [$field => '1 OR 1=1']), 422, 'VALIDATION_ERROR');
    }
    expect_status("reservations ?status=pending' OR '1'='1 → 422",
        $staff->get('api/staff/reservations.php', ['status' => "pending' OR '1'='1"]), 422, 'VALIDATION_ERROR');
    expect_status("reservations ?date=2026-01-01' OR 1=1 → 422",
        $staff->get('api/staff/reservations.php', ['date' => "2026-01-01' OR 1=1"]), 422, 'VALIDATION_ERROR');
    expect_status('table-events ?since_id=0 OR 1=1 → 422', $staff->get('api/staff/table-events.php', ['since_id' => '0 OR 1=1']), 422, 'VALIDATION_ERROR');
    check('  bảng orders còn nguyên, số món không đổi', (int)$db->value('SELECT COUNT(*) FROM orders') === 2
        && count($staff->get('api/staff/menu.php')['json']['data'] ?? []) === $all);

    $name = "<script>alert(1)</script>'\"&";
    $created = $admin->write('POST', 'api/staff/menu.php', [], ['category_id' => 1, 'cuisine_id' => 1, 'name' => $name, 'price' => 1000]);
    check('Tên món chứa HTML và dấu nháy lưu nguyên văn, trả dạng JSON', $created['status'] === 201 && $created['json']['data']['name'] === $name
        && str_starts_with($created['headers']['content-type'] ?? '', 'application/json'), $created);
    $db->run('DELETE FROM menu_items WHERE id = ?', [$created['json']['data']['id'] ?? 0]);
}

function staff_edge_reservations(StaffTestClient $staff, StaffTestDb $db): void
{
    section('Lượt đặt: chuyển trạng thái (T03)');
    $set = fn(int $id, string $status) => $staff->write('PATCH', 'api/staff/reservations.php', ['id' => $id], ['status' => $status]);
    $table = $db->tableId('IN-03');
    $noon = tomorrow('12:00');
    $until = $noon->modify('+90 minutes');

    $id = $db->reservation($table, 'pending', $noon, $until);
    $last = $db->lastEventId();
    expect_status('pending → cancelled', $set($id, 'cancelled'), 200);
    check('  chỉ phát reservation.updated, bàn không đổi', $db->eventsAfter($last) === ["reservation.updated:$id"] && $db->tableStatus($table) === 'available');
    $id = $db->reservation($table, 'confirmed', $noon, $until);
    expect_status('confirmed → cancelled', $set($id, 'cancelled'), 200);

    // Bảng chuyển trạng thái đầy đủ: mọi cặp không có trong BUSINESS_RULES §3 phải bị từ chối.
    $allowed = ['pending' => ['confirmed', 'cancelled'], 'confirmed' => ['checked_in', 'cancelled'], 'checked_in' => ['completed'],
        'completed' => [], 'cancelled' => []];
    foreach ($allowed as $from => $targets) {
        $id = $db->reservation($table, $from, $noon->modify('+1 day'), $until->modify('+1 day'));
        foreach (array_diff(array_keys($allowed), $targets) as $to) {
            expect_status("$from → $to → 409", $set($id, $to), 409, 'INVALID_STATE_TRANSITION');
        }
        check("  lượt $from vẫn giữ nguyên", $db->status('reservations', $id) === $from);
        $db->run('DELETE FROM reservations WHERE id = ?', [$id]);
    }
    expect_status('Trạng thái không tồn tại → 422', $set(1, 'deleted'), 422, 'VALIDATION_ERROR');
    expect_status('Lượt đặt không tồn tại → 404', $set(999999, 'confirmed'), 404, 'NOT_FOUND');

    section('Lượt đặt: điều kiện xác nhận');
    $first = $db->reservation($table, 'confirmed', $noon, $until);
    $overlap = $db->reservation($table, 'pending', $noon->modify('+60 minutes'), $until->modify('+60 minutes'));
    expect_status('Trùng giờ lượt confirmed → 409', $set($overlap, 'confirmed'), 409, 'TABLE_ALREADY_BOOKED');
    $adjacent = $db->reservation($table, 'pending', $until, $until->modify('+30 minutes'));
    $db->run("UPDATE reservations SET status = 'cancelled' WHERE id = ?", [$overlap]);
    expect_status('Liền kề (bắt đầu đúng lúc lượt trước kết thúc) → 200', $set($adjacent, 'confirmed'), 200);
    $db->run('DELETE FROM reservations WHERE id IN (?, ?, ?)', [$first, $overlap, $adjacent]);

    $refuse = function (string $label, int $id, string $code) use ($set, $db): void {
        expect_status($label, $set($id, 'confirmed'), 409, $code);
        $db->run('DELETE FROM reservations WHERE id = ?', [$id]);
    };
    $refuse('Trước giờ mở cửa → 409', $db->reservation($table, 'pending', tomorrow('09:30'), tomorrow('11:00')), 'INVALID_STATE_TRANSITION');
    $refuse('Kết thúc sau giờ đóng cửa → 409', $db->reservation($table, 'pending', tomorrow('21:00'), tomorrow('22:30')), 'INVALID_STATE_TRANSITION');
    $refuse('Khung giờ đã qua → 409', $db->reservation($table, 'pending', $noon->modify('-2 days'), $until->modify('-2 days')), 'INVALID_STATE_TRANSITION');
    $refuse('Quá sức chứa bàn → 409', $db->reservation($db->tableId('IN-02'), 'pending', $noon, $until, 8), 'TABLE_UNAVAILABLE');
    $edge = $db->reservation($table, 'pending', tomorrow('20:30'), tomorrow('22:00'));
    expect_status('Kết thúc đúng giờ đóng cửa → 200', $set($edge, 'confirmed'), 200);
    $db->run('DELETE FROM reservations WHERE id = ?', [$edge]);
    $edge = $db->reservation($db->tableId('QT-05'), 'pending', $noon, $until, 4);
    expect_status('Quiet đúng 4 khách → 200', $set($edge, 'confirmed'), 200);
    $db->run('DELETE FROM reservations WHERE id = ?', [$edge]);
    $db->run("UPDATE restaurant_tables SET physical_status = 'out_of_service' WHERE id = ?", [$table]);
    $refuse('Bàn ngừng phục vụ → 409', $db->reservation($table, 'pending', $noon, $until), 'TABLE_UNAVAILABLE');
    $db->run("UPDATE restaurant_tables SET physical_status = 'available' WHERE id = ?", [$table]);
    $db->run('UPDATE restaurant_areas SET is_active = 0 WHERE id = (SELECT area_id FROM restaurant_tables WHERE id = ?)', [$table]);
    $refuse('Khu vực ngừng hoạt động → 409', $db->reservation($table, 'pending', $noon, $until), 'TABLE_UNAVAILABLE');
    $db->run('UPDATE restaurant_areas SET is_active = 1 WHERE branch_id = 1');

    section('Lượt đặt: điều kiện check-in');
    $early = $db->reservation($table, 'confirmed', new DateTimeImmutable('+5 minutes'), new DateTimeImmutable('+95 minutes'));
    expect_status('Check-in sớm 5 phút → 409', $set($early, 'checked_in'), 409, 'INVALID_STATE_TRANSITION');
    $late = $db->reservation($table, 'confirmed', new DateTimeImmutable('-95 minutes'), new DateTimeImmutable('-5 minutes'));
    expect_status('Check-in sau khi hết khung giờ → 409', $set($late, 'checked_in'), 409, 'INVALID_STATE_TRANSITION');
    $db->run('DELETE FROM reservations WHERE id IN (?, ?)', [$early, $late]);
    $now = $db->current($table);
    foreach (['cleaning', 'occupied', 'out_of_service'] as $physical) {
        $db->run('UPDATE restaurant_tables SET physical_status = ? WHERE id = ?', [$physical, $table]);
        expect_status("Check-in khi bàn $physical → 409", $set($now, 'checked_in'), 409, 'TABLE_UNAVAILABLE');
    }
    $db->run("UPDATE restaurant_tables SET physical_status = 'available' WHERE id = ?", [$table]);
    $last = $db->lastEventId();
    expect_status('Check-in đúng điều kiện → 200', $set($now, 'checked_in'), 200);
    check('  phát đúng hai event theo thứ tự', $db->eventsAfter($last) === ["reservation.updated:$now", "table.status_changed:$table"], $db->eventsAfter($last));
    $last = $db->lastEventId();
    expect_status('Hoàn thành lượt không có đơn → 200', $set($now, 'completed'), 200);
    check('  bàn cleaning, phát đúng hai event', $db->tableStatus($table) === 'cleaning'
        && $db->eventsAfter($last) === ["reservation.updated:$now", "table.status_changed:$table"]);
    $db->run("UPDATE restaurant_tables SET physical_status = 'available' WHERE id = ?", [$table]);
}

function staff_edge_dates(StaffTestClient $staff, StaffTestDb $db): void
{
    section('Lọc ngày theo giờ Việt Nam');
    // Ngày xa, không có dữ liệu seed. 00:00 giờ VN là 17:00 UTC hôm trước.
    $zone = new DateTimeZone('Asia/Ho_Chi_Minh');
    $table = $db->tableId('IN-04');
    $at = fn(string $time) => $db->reservation($table, 'pending', $start = new DateTimeImmutable($time, $zone), $start->modify('+30 minutes'));
    $before = $at('2030-05-09 23:59:59');
    $first = $at('2030-05-10 00:00:00');
    $last = $at('2030-05-10 23:59:59');
    $after = $at('2030-05-11 00:00:00');
    $rows = $staff->get('api/staff/reservations.php', ['date' => '2030-05-10'])['json']['data'] ?? [];
    check('reservations ?date lấy đúng [00:00, 24:00) giờ Việt Nam', array_column($rows, 'id') === [$first, $last], array_column($rows, 'id'));
    $dash = $staff->get('api/staff/dashboard.php', ['date' => '2030-05-10'])['json']['data'] ?? [];
    check('dashboard ?date đếm cùng kết quả', ($dash['reservation_counts']['pending'] ?? null) === 2 && $dash['date'] === '2030-05-10', $dash);
    $rows = $staff->get('api/staff/reservations.php', ['table_id' => $table])['json']['data'] ?? [];
    check('reservations ?table_id sắp theo start_at', array_column($rows, 'id') === [$before, $first, $last, $after], array_column($rows, 'id'));
    check('  thời gian trả về là UTC có hậu tố Z', ($rows[1]['start_at'] ?? '') === '2030-05-09T17:00:00.000000Z', $rows[1]['start_at'] ?? null);
    foreach (['2030-02-30', '30/05/2030', '2030-5-1', ''] as $date) {
        expect_status("dashboard ?date=$date → 422", $staff->get('api/staff/dashboard.php', ['date' => $date]), 422, 'VALIDATION_ERROR');
    }
    $db->run('DELETE FROM reservations WHERE table_id = ?', [$table]);
}

function staff_edge_tables(StaffTestClient $staff, StaffTestDb $db): void
{
    section('Sơ đồ bàn theo thời điểm');
    $table = $db->tableId('IN-06');
    $show = function (array $query) use ($staff, $table): ?string {
        foreach ($staff->get('api/staff/tables.php', $query)['json']['data'] ?? [] as $row) {
            if ($row['id'] === $table) return $row['display_status'];
        }
        return null;
    };
    $iso = fn(DateTimeImmutable $time) => ['start_at' => $time->format(DATE_ATOM)];
    $noon = tomorrow('12:00');
    $id = $db->reservation($table, 'confirmed', $noon, $noon->modify('+90 minutes'));
    check('Trong khung đã đặt → reserved', $show($iso($noon)) === 'reserved');
    check('Khung xem 90 phút chạm phần đầu lượt đặt → reserved', $show($iso($noon->modify('-89 minutes'))) === 'reserved');
    check('Khung xem kết thúc đúng lúc lượt đặt bắt đầu → available', $show($iso($noon->modify('-90 minutes'))) === 'available');
    check('Khung xem bắt đầu đúng lúc lượt đặt kết thúc → available', $show($iso($noon->modify('+90 minutes'))) === 'available');
    $db->run("UPDATE reservations SET status = 'cancelled' WHERE id = ?", [$id]);
    check('Lượt đã hủy không giữ bàn', $show($iso($noon)) === 'available');
    foreach (['occupied', 'cleaning'] as $physical) {
        $db->run('UPDATE restaurant_tables SET physical_status = ? WHERE id = ?', [$physical, $table]);
        check("Bàn $physical: hiện tại hiển thị $physical", $show([]) === $physical);
        check("  ngày mai hiển thị available", $show($iso($noon)) === 'available');
    }
    $db->run("UPDATE restaurant_tables SET physical_status = 'out_of_service' WHERE id = ?", [$table]);
    check('Bàn ngừng phục vụ luôn hiển thị out_of_service', $show([]) === 'out_of_service' && $show($iso($noon)) === 'out_of_service');
    $db->run("UPDATE restaurant_tables SET physical_status = 'available' WHERE id = ?", [$table]);
    expect_status('start_at thiếu múi giờ → 422', $staff->get('api/staff/tables.php', ['start_at' => '2030-01-01T12:00:00']), 422, 'VALIDATION_ERROR');
    $rows = $staff->get('api/staff/tables.php', ['area_id' => 3])['json']['data'] ?? [];
    check('Lọc khu vực VIP: 6 bàn, vip_rate 5', count($rows) === 6 && array_unique(array_column($rows, 'vip_rate')) === [5]);
    expect_status('Khu vực của chi nhánh khác → 403', $staff->get('api/staff/tables.php', ['area_id' => 5]), 403, 'FORBIDDEN');
    expect_status('Khu vực không tồn tại → 404', $staff->get('api/staff/tables.php', ['area_id' => 9999]), 404, 'NOT_FOUND');
}

function staff_edge_menu(StaffTestClient $staff, StaffTestClient $admin, StaffTestDb $db): void
{
    section('Thực đơn: tạo, sửa, tìm');
    $item = ['category_id' => 2, 'cuisine_id' => 3, 'name' => 'Món kiểm thử ZZ', 'price' => 12345];
    expect_status('Staff tạo món → 403', $staff->write('POST', 'api/staff/menu.php', [], $item), 403, 'FORBIDDEN');
    expect_status('Admin thiếu CSRF → 403', $admin->request('POST', 'api/staff/menu.php', [], $item), 403, 'CSRF_INVALID');
    $bad = ['thiếu tên' => array_diff_key($item, ['name' => 1]), 'tên toàn khoảng trắng' => ['name' => '  '] + $item,
        'tên dài 151 ký tự' => ['name' => str_repeat('ă', 151)] + $item, 'giá thập phân' => ['price' => 1.5] + $item,
        'giá vượt DECIMAL(12,0)' => ['price' => 1_000_000_000_000] + $item, 'loại món không tồn tại' => ['category_id' => 999] + $item,
        'is_available không phải boolean' => ['is_available' => 'yes'] + $item, 'trường lạ' => ['id' => 5] + $item,
        'ảnh //evil.example' => ['image_url' => '//evil.example/a.png'] + $item];
    foreach ($bad as $label => $body) {
        expect_status("Tạo món $label → 422", $admin->write('POST', 'api/staff/menu.php', [], $body), 422, 'VALIDATION_ERROR');
    }
    $last = $db->lastEventId();
    $created = $admin->write('POST', 'api/staff/menu.php', [], $item);
    $new = $created['json']['data'] ?? [];
    $id = $new['id'] ?? 0;
    check('Admin tạo món → 201, mặc định đang bán', $created['status'] === 201 && ($new['is_available'] ?? null) === true && $new['price'] === 12345
        && $new['image_url'] === null, $created);
    check('  phát đúng một menu.updated toàn hệ thống', $db->eventsAfter($last) === ["menu.updated:$id"]
        && $db->value('SELECT branch_id FROM change_events WHERE id = ?', [$last + 1]) === null);
    $ids = fn(array $query) => array_column($staff->get('api/staff/menu.php', $query)['json']['data'] ?? [], 'id');
    check('Tìm theo một phần tên', $ids(['q' => 'kiểm thử']) === [$id]);
    check('Kết hợp tên, loại món, nền ẩm thực', $ids(['q' => 'ZZ', 'category_id' => 2, 'cuisine_id' => 3]) === [$id]
        && $ids(['q' => 'ZZ', 'category_id' => 1]) === []);
    $patched = $admin->write('PATCH', 'api/staff/menu.php', ['id' => $id], ['is_available' => false]);
    check('Sửa một trường giữ nguyên trường khác', ($patched['json']['data']['is_available'] ?? null) === false
        && ['name' => $item['name'], 'price' => 12345] === array_intersect_key($patched['json']['data'], ['name' => 1, 'price' => 1]), $patched);
    check('Staff vẫn thấy món ngừng bán', $ids(['q' => 'ZZ']) === [$id]);
    expect_status('PATCH {} → 422', $admin->write('PATCH', 'api/staff/menu.php', ['id' => $id], (object)[]), 422, 'VALIDATION_ERROR');
    expect_status('PATCH món không tồn tại → 404', $admin->write('PATCH', 'api/staff/menu.php', ['id' => 99999], ['price' => 1]), 404, 'NOT_FOUND');
    $db->run('DELETE FROM menu_items WHERE id = ?', [$id]);
}

function staff_edge_orders(StaffTestClient $staff, StaffTestClient $admin, StaffTestDb $db): void
{
    section('Đơn gọi món: điều kiện (T05)');
    $vip = $db->tableId('VIP-04');
    $booking = $db->seated($vip);
    $indoor = $db->tableId('IN-07');
    $indoorBooking = $db->seated($indoor);
    $post = fn(array $items, ?int $table = null, ?int $reservation = null) => $staff->write('POST', 'api/staff/orders.php', [],
        ['table_id' => $table ?? $vip, 'reservation_id' => $reservation ?? $booking, 'items' => $items]);
    $one = fn(int $menuId, int $quantity = 1) => [['menu_item_id' => $menuId, 'quantity' => $quantity]];
    $menuItem = function (int $price) use ($db): int {
        $db->run("INSERT INTO menu_items (category_id, cuisine_id, name, price, is_available, created_at, updated_at)
            VALUES (1, 1, 'Món test', ?, 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))", [$price]);
        return (int)$db->pdo->lastInsertId();
    };
    $orders = (int)$db->value('SELECT COUNT(*) FROM orders');
    $last = $db->lastEventId();

    $db->run('UPDATE menu_items SET is_available = 0 WHERE id = 2');
    expect_status('Món ngừng bán → 422', $post($one(2)), 422, 'VALIDATION_ERROR');
    expect_status('Một món hợp lệ và một món ngừng bán → 422', $post([...$one(1), ...$one(2)]), 422, 'VALIDATION_ERROR');
    $db->run('UPDATE menu_items SET is_available = 1 WHERE id = 2');
    $db->run('UPDATE menu_categories SET is_active = 0 WHERE id = 1');
    expect_status('Loại món ngừng hoạt động → 422', $post($one(1)), 422, 'VALIDATION_ERROR');
    $db->run('UPDATE menu_categories SET is_active = 1 WHERE id = 1');
    $db->run('UPDATE cuisines SET is_active = 0 WHERE id = 1');
    expect_status('Nền ẩm thực ngừng hoạt động → 422', $post($one(1)), 422, 'VALIDATION_ERROR');
    $db->run('UPDATE cuisines SET is_active = 1 WHERE id = 1');
    expect_status('Món không tồn tại → 422', $post($one(99999)), 422, 'VALIDATION_ERROR');
    expect_status('Đơn không có món → 422', $post([]), 422, 'VALIDATION_ERROR');
    expect_status('Số lượng âm → 422', $post($one(1, -1)), 422, 'VALIDATION_ERROR');
    expect_status('Số lượng thập phân → 422', $post([['menu_item_id' => 1, 'quantity' => 1.5]]), 422, 'VALIDATION_ERROR');
    expect_status('Tổng tiền vượt DECIMAL(12,0) → 422', $post($one(1, 4_294_967_295)), 422, 'VALIDATION_ERROR');
    expect_status('Lượt đặt không thuộc bàn đã chọn → 422', $post($one(1), $indoor, $booking), 422, 'VALIDATION_ERROR');
    expect_status('Lượt đặt không tồn tại → 404', $post($one(1), $vip, 999999), 404, 'NOT_FOUND');
    $foreignTable = $db->tableId('VIP-04', 2);
    $foreign = $db->seated($foreignTable);
    expect_status('Bàn của chi nhánh khác → 403', $post($one(1), $foreignTable, $foreign), 403, 'FORBIDDEN');
    expect_status('Lượt đặt của chi nhánh khác → 403', $post($one(1), $vip, $foreign), 403, 'FORBIDDEN');
    $db->run("UPDATE restaurant_tables SET physical_status = 'cleaning' WHERE id = ?", [$vip]);
    expect_status('Bàn không ở trạng thái occupied → 409', $post($one(1)), 409, 'TABLE_UNAVAILABLE');
    $db->run("UPDATE restaurant_tables SET physical_status = 'occupied' WHERE id = ?", [$vip]);
    check('Không request lỗi nào tạo đơn hoặc event', (int)$db->value('SELECT COUNT(*) FROM orders') === $orders && $db->lastEventId() === $last);

    section('Hóa đơn và phụ phí VIP');
    $money = fn(array $response) => array_map(fn($key) => $response['json']['data'][$key] ?? null,
        ['subtotal_amount', 'vip_rate', 'vip_fee', 'total_amount']);
    $expect = function (string $label, array $response, array $amounts) use ($money): void {
        check("$label → " . implode(' / ', $amounts), $response['status'] === 201 && $money($response) === $amounts, $response);
    };
    $expect('VIP 457.000 (BUSINESS_RULES §7)', $post($one($menuItem(457000))), [457000, 5, 22850, 479850]);
    $expect('Bàn thường 242.000', $post($one($menuItem(242000)), $indoor, $indoorBooking), [242000, 0, 0, 242000]);
    $expect('Làm tròn: 5% của 10 = 0,5 → 1', $post($one($menuItem(10))), [10, 5, 1, 11]);
    $expect('Làm tròn: 5% của 9 = 0,45 → 0', $post($one($menuItem(9))), [9, 5, 0, 9]);
    $expect('Món giá 0', $post($one($menuItem(0))), [0, 5, 0, 0]);
    $a = $menuItem(45000);
    $b = $menuItem(30000);
    $response = $post([['menu_item_id' => $b, 'quantity' => 3], ['menu_item_id' => $a, 'quantity' => 2]]);
    $expect('Nhiều món, nhiều số lượng', $response, [180000, 5, 9000, 189000]);
    $orderId = $response['json']['data']['id'] ?? 0;
    $admin->write('PATCH', 'api/staff/menu.php', ['id' => $a], ['price' => 99000]);
    $stored = current(array_filter($staff->get('api/staff/orders.php', ['table_id' => $vip])['json']['data'] ?? [], fn($o) => $o['id'] === $orderId));
    check('Admin đổi giá sau đó: đơn cũ giữ giá đã chụp', ($stored['total_amount'] ?? 0) === 189000
        && in_array(45000, array_column($stored['items'] ?? [], 'unit_price'), true), $stored);

    $cancel = fn(int $id, string $status) => $staff->write('PATCH', 'api/staff/orders.php', ['id' => $id], ['status' => $status]);
    expect_status('Đơn open → open → 409', $cancel($orderId, 'open'), 409, 'INVALID_STATE_TRANSITION');
    expect_status('Hủy đơn đang mở', $cancel($orderId, 'cancelled'), 200);
    expect_status('Đơn đã hủy không hoàn thành được → 409', $cancel($orderId, 'completed'), 409, 'INVALID_STATE_TRANSITION');
    expect_status('Đơn không tồn tại → 404', $cancel(999999, 'completed'), 404, 'NOT_FOUND');
    $db->run("UPDATE orders SET status = 'cancelled' WHERE reservation_id = ?", [$booking]);
    expect_status('Lượt chỉ có đơn đã hủy thì hoàn thành được',
        $staff->write('PATCH', 'api/staff/reservations.php', ['id' => $booking], ['status' => 'completed']), 200);
    expect_status('Không tạo đơn cho lượt đã hoàn thành → 409', $post($one(1)), 409, 'INVALID_STATE_TRANSITION');
}

// Ép append_event() lỗi SAU khi đã cập nhật nghiệp vụ, bằng cách đặt bộ đếm sự kiện tới giới hạn.
// Nếu nghiệp vụ và event không chung transaction, dữ liệu sẽ bị đổi dù API trả 500.
function staff_edge_rollback(StaffTestClient $staff, StaffTestClient $admin, StaffTestDb $db): void
{
    section('Rollback: lỗi giữa transaction không để lại dữ liệu hay event (T05)');
    $max = 9007199254740991;
    $real = $db->value('SELECT payload FROM change_events WHERE id = 0');
    $limit = fn(int $last) => $db->run('UPDATE change_events SET payload = ? WHERE id = 0', [json_encode(['last_id' => $last])]);
    $table = $db->tableId('IN-08');
    $booking = $db->current($table);
    $vip = $db->tableId('VIP-05');
    $seated = $db->seated($vip);
    $order = $staff->write('POST', 'api/staff/orders.php', [], ['table_id' => $vip, 'reservation_id' => $seated,
        'items' => [['menu_item_id' => 1, 'quantity' => 1]]])['json']['data']['id'] ?? 0;
    $real = $db->value('SELECT payload FROM change_events WHERE id = 0');
    $snapshot = fn() => [
        $db->run('SELECT id, physical_status FROM restaurant_tables ORDER BY id')->fetchAll(),
        $db->run('SELECT id, status FROM reservations ORDER BY id')->fetchAll(),
        $db->run('SELECT id, status FROM orders ORDER BY id')->fetchAll(),
        $db->value('SELECT COUNT(*) FROM order_items'),
        $db->run('SELECT id, name, price FROM menu_items ORDER BY id')->fetchAll(),
        $db->run('SELECT id, event_type FROM change_events ORDER BY id')->fetchAll(),
    ];
    $before = $snapshot();
    $free = $db->tableId('QT-02');
    $writes = [
        'đổi trạng thái bàn' => fn() => $staff->write('PATCH', 'api/staff/tables.php', ['id' => $free], ['physical_status' => 'out_of_service']),
        'hủy lượt đặt' => fn() => $staff->write('PATCH', 'api/staff/reservations.php', ['id' => $booking], ['status' => 'cancelled']),
        'check-in' => fn() => $staff->write('PATCH', 'api/staff/reservations.php', ['id' => $booking], ['status' => 'checked_in']),
        'tạo đơn' => fn() => $staff->write('POST', 'api/staff/orders.php', [], ['table_id' => $vip, 'reservation_id' => $seated,
            'items' => [['menu_item_id' => 1, 'quantity' => 1]]]),
        'hoàn thành đơn' => fn() => $staff->write('PATCH', 'api/staff/orders.php', ['id' => $order], ['status' => 'completed']),
        'sửa món' => fn() => $admin->write('PATCH', 'api/staff/menu.php', ['id' => 1], ['price' => 1]),
        'tạo món' => fn() => $admin->write('POST', 'api/staff/menu.php', [], ['category_id' => 1, 'cuisine_id' => 1, 'name' => 'X', 'price' => 1]),
    ];
    try {
        foreach ($writes as $label => $write) {
            $limit($max);
            $response = $write();
            check("Lỗi khi ghi event lúc $label → 500 không lộ chi tiết", $response['status'] === 500
                && $response['json'] === ['success' => false, 'message' => 'Máy chủ gặp lỗi.', 'error' => ['code' => 'INTERNAL_ERROR', 'details' => []]], $response);
            check('  dữ liệu và event giữ nguyên', $snapshot() === $before);
        }
        // Check-in ghi hai event: event đầu ghi được, event thứ hai lỗi thì cả hai phải mất.
        $limit($max - 1);
        check('Lỗi ở event thứ hai của check-in → 500', $writes['check-in']()['status'] === 500);
        check('  event đầu và trạng thái cũng bị rollback', $snapshot() === $before
            && json_decode($db->value('SELECT payload FROM change_events WHERE id = 0'), true) === ['last_id' => $max - 1]);
    } finally {
        $db->run('UPDATE change_events SET payload = ? WHERE id = 0', [$real]);
    }
    expect_status('Sau khi hết lỗi, check-in chạy bình thường', $writes['check-in'](), 200);
}

function staff_edge_event_pages(StaffTestClient $staff, StaffTestClient $other, StaffTestDb $db): void
{
    section('Long Polling: phân trang 100 sự kiện');
    $start = $db->lastEventId();
    $db->pdo->beginTransaction();
    $insert = $db->pdo->prepare("INSERT INTO change_events (id, branch_id, event_type, entity_id, payload, created_at)
        VALUES (?, ?, 'table.status_changed', 1, '{}', UTC_TIMESTAMP(6))");
    // Xen kẽ hai chi nhánh: 205 sự kiện của HCM01 và 205 của HCM02.
    for ($i = 1; $i <= 410; $i++) $insert->execute([$start + $i, $i % 2 ? 1 : 2]);
    $db->run('UPDATE change_events SET payload = ? WHERE id = 0', [json_encode(['last_id' => $start + 410])]);
    $db->pdo->commit();
    $cursor = $start;
    $seen = [];
    $pages = [];
    do {
        $page = staff_poll($staff, ['since_id' => $cursor])['json']['data'];
        $pages[] = [count($page['events']), $page['has_more']];
        $seen = [...$seen, ...array_column($page['events'], 'id')];
        $cursor = $page['next_since_id'];
    } while ($page['has_more']);
    check('205 sự kiện trả thành 100 + 100 + 5, has_more đúng', $pages === [[100, true], [100, true], [5, false]], $pages);
    check('  không thiếu, không lặp, không lẫn chi nhánh khác', $seen === range($start + 1, $start + 409, 2));
    $page = staff_poll($other, ['since_id' => $start + 409])['json']['data'];
    check('  HCM02 đọc từ giữa chỉ nhận sự kiện của mình', array_column($page['events'], 'id') === [$start + 410]);
    expect_status('since_id âm → 422', staff_poll($staff, ['since_id' => -1]), 422, 'VALIDATION_ERROR');
    expect_status('Thiếu cả bootstrap và since_id → 422', staff_poll($staff, []), 422, 'VALIDATION_ERROR');
    expect_status('Gửi cả bootstrap và since_id → 422', staff_poll($staff, ['bootstrap' => 1, 'since_id' => 0]), 422, 'VALIDATION_ERROR');
}
