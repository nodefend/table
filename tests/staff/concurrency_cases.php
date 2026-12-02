<?php
declare(strict_types=1);

// Test thao tác đồng thời (T02, T03). Cần nhiều server vì PHP built-in server xử lý một request mỗi lúc.
//
// Gửi hai request "cùng lúc" chưa chứng minh được gì: chúng có thể chạy nối tiếp. Vì vậy race()
// giữ khóa một hàng trong DB, gửi từng request và đợi tới khi InnoDB báo tất cả đang CHỜ khóa,
// rồi mới nhả khóa để chúng tranh chấp thật.

/**
 * @param array<int, array{0: StaffTestClient, 1: string, 2: string, 3: array, 4: mixed}> $requests
 *        [client, method, path, query, body]; mỗi client phải gửi tới một server khác nhau.
 * @param ?callable $beforeRelease chạy trong transaction đang giữ khóa, ngay trước khi nhả.
 */
function race(StaffTestDb $db, string $lockSql, array $requests, ?callable $beforeRelease = null): array
{
    $holder = $db->connect();
    $holder->beginTransaction();
    $holder->query($lockSql)->fetchAll();
    $multi = curl_multi_init();
    $handles = [];
    $pump = function (callable $done) use ($multi): bool {
        for ($i = 0; $i < 1000; $i++) {
            curl_multi_exec($multi, $running);
            // InnoDB chỉ làm mới INNODB_TRX khi cách lần đọc trước hơn 0,1 giây; đọc dày hơn sẽ luôn thấy bản cũ.
            if ($i % 15 === 14 && $done($running)) return true;
            usleep(10000);
        }
        return false;
    };
    try {
        foreach ($requests as [$client, $method, $path, $query, $body]) {
            $handle = $client->prepare($method, $path, $query, $body, ['X-CSRF-Token' => $client->csrf]);
            curl_multi_add_handle($multi, $handle);
            $handles[] = $handle;
            $expected = count($handles);
            if (!$pump(fn() => (int)$db->value("SELECT COUNT(*) FROM information_schema.INNODB_TRX WHERE trx_state = 'LOCK WAIT'") >= $expected)) {
                throw new RuntimeException("Request thứ $expected không chờ khóa như dự kiến: test không tạo được tranh chấp.");
            }
        }
        if ($beforeRelease) $beforeRelease($holder);
        $holder->commit();
        if (!$pump(fn($running) => $running === 0)) throw new RuntimeException('Request không kết thúc sau khi nhả khóa.');
        $responses = [];
        foreach ($requests as $index => [$client]) {
            $responses[] = $client->response((string)curl_multi_getcontent($handles[$index]));
        }
        return $responses;
    } finally {
        if ($holder->inTransaction()) $holder->rollBack();
        foreach ($handles as $handle) curl_multi_remove_handle($multi, $handle);
        curl_multi_close($multi);
    }
}

function statuses(array $responses): array
{
    return array_column($responses, 'status');
}

/** @param string[] $bases ba server cùng DB test */
function run_staff_concurrency_cases(array $bases, StaffTestDb $db): void
{
    [$one, $two, $three] = $bases;
    $a = new StaffTestClient($one);
    $b = new StaffTestClient($two);
    $c = new StaffTestClient($three);
    $a->login('staff_demo', 'StaffDemo@123');
    $b->login('admin_demo', 'AdminDemo@123');
    $c->login('staff_hcm02', 'StaffDemo@123');

    $tableLock = fn(int $id) => "SELECT id FROM restaurant_tables WHERE id = $id FOR UPDATE";
    $reservation = fn(StaffTestClient $client, int $id, string $status) =>
        [$client, 'PATCH', 'api/staff/reservations.php', ['branch_id' => 1, 'id' => $id], ['status' => $status]];
    $table = fn(StaffTestClient $client, int $id, string $status) =>
        [$client, 'PATCH', 'api/staff/tables.php', ['branch_id' => 1, 'id' => $id], ['physical_status' => $status]];
    $order = fn(StaffTestClient $client, int $id, string $status) =>
        [$client, 'PATCH', 'api/staff/orders.php', ['branch_id' => 1, 'id' => $id], ['status' => $status]];
    $create = fn(StaffTestClient $client, int $tableId, int $booking, int $menu = 1) =>
        [$client, 'POST', 'api/staff/orders.php', ['branch_id' => 1],
            ['table_id' => $tableId, 'reservation_id' => $booking, 'items' => [['menu_item_id' => $menu, 'quantity' => 1]]]];

    section('Đồng thời: cùng một lượt đặt');
    $id = $db->tableId('OUT-02');
    $booking = $db->current($id);
    $last = $db->lastEventId();
    $result = race($db, $tableLock($id), [$reservation($a, $booking, 'checked_in'), $reservation($b, $booking, 'checked_in')]);
    check('Hai người check-in cùng lượt: một 200, một 409', statuses($result) === [200, 409], $result);
    check('  chỉ một cặp event', $db->eventsAfter($last) === ["reservation.updated:$booking", "table.status_changed:$id"], $db->eventsAfter($last));
    $last = $db->lastEventId();
    $result = race($db, $tableLock($id), [$reservation($a, $booking, 'completed'), $reservation($b, $booking, 'completed')]);
    check('Hai người hoàn thành cùng lượt: một 200, một 409', statuses($result) === [200, 409], $result);
    check('  chỉ một cặp event, bàn cleaning', count($db->eventsAfter($last)) === 2 && $db->tableStatus($id) === 'cleaning');

    foreach ([['checked_in', 'cancelled', 'occupied'], ['cancelled', 'checked_in', 'available']] as [$first, $second, $physical]) {
        $id = $db->tableId($first === 'checked_in' ? 'OUT-03' : 'OUT-05');
        $db->run('DELETE FROM reservations WHERE table_id = ?', [$id]);
        $booking = $db->current($id);
        $result = race($db, $tableLock($id), [$reservation($a, $booking, $first), $reservation($b, $booking, $second)]);
        check("$first và $second cùng lúc: người trước thắng, người sau 409", statuses($result) === [200, 409], $result);
        check("  lượt $first, bàn $physical", $db->status('reservations', $booking) === $first && $db->tableStatus($id) === $physical);
    }

    section('Đồng thời: cùng một bàn');
    $id = $db->tableId('OUT-06');
    $x = $db->current($id);
    $y = $db->current($id);   // dữ liệu chồng giờ cố ý, để chỉ còn khóa và kiểm tra của server bảo vệ
    $result = race($db, $tableLock($id), [$reservation($a, $x, 'checked_in'), $reservation($b, $y, 'checked_in')]);
    check('Check-in hai lượt khác nhau trên một bàn: một 200, một 409 TABLE_UNAVAILABLE',
        statuses($result) === [200, 409] && $result[1]['json']['error']['code'] === 'TABLE_UNAVAILABLE', $result);
    check('  chỉ một lượt checked_in', [$db->status('reservations', $x), $db->status('reservations', $y)] === ['checked_in', 'confirmed']);

    $id = $db->tableId('OUT-07');
    $x = $db->reservation($id, 'pending', tomorrow('12:00'), tomorrow('13:30'));
    $y = $db->reservation($id, 'pending', tomorrow('13:00'), tomorrow('14:30'));
    $result = race($db, $tableLock($id), [$reservation($a, $x, 'cancelled'), $reservation($b, $y, 'confirmed')]);
    check('Hủy một lượt và xác nhận lượt chồng giờ: người sau thấy kết quả đã commit', statuses($result) === [200, 200], $result);
    $x = $db->reservation($id, 'pending', tomorrow('12:00'), tomorrow('13:30'));
    $result = race($db, $tableLock($id), [$reservation($a, $x, 'confirmed'), $reservation($b, $y, 'cancelled')]);
    check('Thứ tự ngược: xác nhận trước bị 409 vì lượt kia còn giữ bàn',
        statuses($result) === [409, 200] && $result[0]['json']['error']['code'] === 'TABLE_ALREADY_BOOKED', $result);

    $id = $db->tableId('OUT-08');
    $last = $db->lastEventId();
    $result = race($db, $tableLock($id), [$table($a, $id, 'out_of_service'), $table($b, $id, 'out_of_service')]);
    check('Hai người ngừng phục vụ cùng bàn: một 200, một 409', statuses($result) === [200, 409], $result);
    check('  chỉ một event', $db->eventsAfter($last) === ["table.status_changed:$id"]);

    $id = $db->tableId('IN-02');
    $booking = $db->current($id);
    $result = race($db, $tableLock($id), [$table($a, $id, 'out_of_service'), $reservation($b, $booking, 'checked_in')]);
    check('Ngừng phục vụ và check-in cùng lúc: không đóng được bàn còn lượt đặt',
        statuses($result) === [409, 200] && $db->tableStatus($id) === 'occupied', $result);

    // Giả lập Customer API (TV1) theo đúng quy ước khóa: khóa hàng bàn rồi mới ghi lượt đặt.
    $id = $db->tableId('IN-03');
    $result = race($db, $tableLock($id), [$table($a, $id, 'out_of_service')], function (PDO $holder) use ($id): void {
        $insert = $holder->prepare("INSERT INTO reservations (reservation_code, table_id, customer_name, phone, party_size, start_at, end_at,
            status, created_at, updated_at) VALUES ('FIX-CUSTOMER', ?, 'Khach', '0000000301', 2, ?, ?, 'pending', UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))");
        $utc = new DateTimeZone('UTC');
        $insert->execute([$id, tomorrow('12:00')->setTimezone($utc)->format('Y-m-d H:i:s'), tomorrow('13:30')->setTimezone($utc)->format('Y-m-d H:i:s')]);
    });
    check('Khách đặt bàn trong lúc Staff chờ ngừng phục vụ: Staff 409',
        statuses($result) === [409] && $result[0]['json']['error']['code'] === 'TABLE_HAS_ACTIVE_RESERVATIONS', $result);

    section('Đồng thời: đơn gọi món');
    $id = $db->tableId('VIP-01');
    $booking = $db->seated($id);
    $result = race($db, $tableLock($id), [$reservation($a, $booking, 'completed'), $create($b, $id, $booking)]);
    check('Hoàn thành lượt trước, tạo đơn sau: đơn bị 409', statuses($result) === [200, 409], $result);
    check('  lượt đã hoàn thành không có đơn nào', (int)$db->value('SELECT COUNT(*) FROM orders WHERE reservation_id = ?', [$booking]) === 0);
    $id = $db->tableId('VIP-02');
    $booking = $db->seated($id);
    $result = race($db, $tableLock($id), [$create($a, $id, $booking), $reservation($b, $booking, 'completed')]);
    check('Tạo đơn trước, hoàn thành lượt sau: lượt bị 409 ORDER_STILL_OPEN',
        statuses($result) === [201, 409] && $result[1]['json']['error']['code'] === 'ORDER_STILL_OPEN', $result);
    $orderId = $result[0]['json']['data']['id'] ?? 0;
    $last = $db->lastEventId();
    $result = race($db, $tableLock($id), [$order($a, $orderId, 'completed'), $order($b, $orderId, 'cancelled')]);
    check('Hoàn thành và hủy cùng một đơn: một 200, một 409', statuses($result) === [200, 409], $result);
    check('  đơn completed, chỉ một event', $db->status('orders', $orderId) === 'completed' && $db->eventsAfter($last) === ["order.updated:$orderId"]);
    $result = race($db, $tableLock($id), [$create($a, $id, $booking), $create($b, $id, $booking)]);
    check('Hai nhân viên cùng tạo đơn cho một lượt: hai đơn riêng, mỗi đơn 47250',
        statuses($result) === [201, 201] && $result[0]['json']['data']['id'] !== $result[1]['json']['data']['id']
        && array_map(fn($r) => $r['json']['data']['total_amount'], $result) === [47250, 47250], $result);
    $result = race($db, 'SELECT id FROM menu_items WHERE id = 1 FOR UPDATE', [$create($a, $id, $booking)],
        fn(PDO $holder) => $holder->exec('UPDATE menu_items SET price = 60000 WHERE id = 1'));
    check('Giá đổi trong lúc đơn chờ: đơn dùng giá mới đã commit',
        statuses($result) === [201] && $result[0]['json']['data']['total_amount'] === 63000, $result);
    $result = race($db, 'SELECT id FROM menu_items WHERE id = 1 FOR UPDATE', [$create($a, $id, $booking)],
        fn(PDO $holder) => $holder->exec('UPDATE menu_items SET is_available = 0 WHERE id = 1'));
    check('Món ngừng bán trong lúc đơn chờ: 422, không tạo đơn', statuses($result) === [422], $result);

    section('Đồng thời: thứ tự event giữa các chi nhánh');
    $result = [];
    $last = $db->lastEventId();
    $sentinel = 'SELECT id FROM change_events WHERE id = 0 FOR UPDATE';
    $idA = $db->tableId('QT-01');
    $idB = $db->tableId('QT-02');
    $idC = $db->tableId('QT-01', 2);
    $during = null;
    $result = race($db, $sentinel, [$table($a, $idA, 'out_of_service'), $table($b, $idB, 'out_of_service'),
        [$c, 'PATCH', 'api/staff/tables.php', ['id' => $idC], ['physical_status' => 'out_of_service']]],
        function () use ($db, $last, &$during): void { $during = $db->eventsAfter($last); });
    check('Ba giao dịch ở hai chi nhánh cùng chờ bộ đếm: đều 200', statuses($result) === [200, 200, 200], $result);
    check('  khi chưa commit không ai đọc được event', $during === [], $during);
    $events = $db->run('SELECT id, branch_id, entity_id FROM change_events WHERE id > ? ORDER BY id', [$last])->fetchAll();
    $entities = array_column($events, 'entity_id');
    sort($entities);
    $wanted = [$idA, $idB, $idC];
    sort($wanted);
    check('  ID liên tiếp, không trùng, đúng ba bàn', array_column($events, 'id') === [$last + 1, $last + 2, $last + 3] && $entities === $wanted, $events);
    check('  bộ đếm bằng ID lớn nhất', json_decode($db->value('SELECT payload FROM change_events WHERE id = 0'), true) === ['last_id' => $last + 3]);

    section('Đồng thời: Long Polling');
    $poll = function (StaffTestClient $client, array $query, callable $meanwhile): array {
        $handle = $client->prepare('GET', 'api/staff/table-events.php', $query);
        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $handle);
        $started = hrtime(true);
        $acted = false;
        do {
            curl_multi_exec($multi, $running);
            if (!$acted && hrtime(true) - $started > 600_000_000) {   // request chờ đã nằm trong vòng lặp của server
                $acted = true;
                $still = $running > 0;
                $extra = $meanwhile();
            }
            usleep(5000);
        } while ($running > 0);
        $response = $client->response((string)curl_multi_getcontent($handle));
        curl_multi_remove_handle($multi, $handle);
        curl_multi_close($multi);
        return [$response, $extra ?? null, $still ?? false];
    };
    $same = $a->on($two);   // cùng session với $a, gửi qua server khác
    $id = $db->tableId('QT-03');
    [$response, $write, $held] = $poll($a, ['since_id' => $db->lastEventId()], fn() => $same->write('PATCH', 'api/staff/tables.php',
        ['id' => $id], ['physical_status' => 'out_of_service']));
    check('Request chờ không giữ khóa session: cùng phiên vẫn PATCH được ngay', $held && $write['status'] === 200 && $write['ms'] < 1000, $write);
    check('Event tới thì request chờ trả về trước timeout', $response['status'] === 200
        && array_column($response['json']['data']['events'], 'entity_id') === [$id] && $response['ms'] < 1900, $response);
    [$response] = $poll($c, ['since_id' => $db->lastEventId()], fn() => $same->write('PATCH', 'api/staff/tables.php',
        ['id' => $id], ['physical_status' => 'available']));
    check('HCM02 đang chờ không nhận event HCM01, giữ tới timeout', $response['status'] === 200
        && $response['json']['data']['events'] === [] && $response['ms'] >= 1900, $response);
    [$response] = $poll($a, ['since_id' => $db->lastEventId()], function () use ($db): void {
        $db->run("UPDATE users SET is_active = 0 WHERE username = 'staff_demo'");
    });
    check('Khóa tài khoản khi đang chờ: 401 trước timeout', $response['status'] === 401 && $response['ms'] < 1900, $response);
    $db->run("UPDATE users SET is_active = 1 WHERE username = 'staff_demo'");
    $a->login('staff_demo', 'StaffDemo@123');
    $same = $a->on($two);
    $last = $db->lastEventId();
    [$response, $logout] = $poll($a, ['since_id' => $last], function () use ($same, $b, $two, $db, $id) {
        $logout = $same->write('POST', 'api/staff/logout.php', [], (object)[]);
        // Event xuất hiện sau khi đăng xuất không được trả cho request chờ của phiên cũ.
        $b->write('PATCH', 'api/staff/tables.php', ['branch_id' => 1, 'id' => $id], ['physical_status' => 'out_of_service']);
        return $logout;
    });
    check('Đăng xuất khi đang chờ: request chờ trả 401, không trả event', $logout['status'] === 200 && $response['status'] === 401
        && $db->lastEventId() === $last + 1, $response);
}
