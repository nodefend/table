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
