<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/staff_page.php';

$session = staff_page_session();

$metrics = [
    'Trạng thái bàn hiện tại' => [
        'table_counts.available' => 'Sẵn sàng',
        'table_counts.occupied' => 'Đang phục vụ',
        'table_counts.cleaning' => 'Đang dọn',
        'table_counts.out_of_service' => 'Ngừng phục vụ',
    ],
    'Lượt đặt theo ngày' => [
        'reservation_counts.pending' => 'Chờ xác nhận',
        'reservation_counts.confirmed' => 'Đã xác nhận',
        'reservation_counts.checked_in' => 'Đã check-in',
        'reservation_counts.completed' => 'Hoàn thành',
        'reservation_counts.cancelled' => 'Đã hủy',
    ],
    'Đơn gọi món hiện tại' => [
        'open_order_count' => 'Đang mở',
    ],
];
$tasks = [
    'reservation_counts.pending' => ['reservations.php', 'lượt chờ xác nhận trong ngày'],
    'table_counts.cleaning' => ['tables.php', 'bàn cần dọn'],
    'open_order_count' => ['orders.php', 'đơn đang mở'],
];
?>
<!doctype html>
<html lang="vi">
<head>
    <?php staff_page_head('Tổng quan Staff', 'dashboard', $session); ?>
</head>
<body>
    <main class="tf-container staff-dashboard" data-staff-dashboard data-role="<?= staff_page_escape($session['role']) ?>">
        <?php staff_page_header('Tổng quan TableFlow', 'dashboard', $session); ?>

        <p class="tf-alert tf-alert--error" data-staff-error role="alert" hidden></p>

        <div class="tf-card staff-dashboard__filters">
            <label class="tf-label">
                Chi nhánh
                <select class="tf-input" name="branch_id" disabled>
                    <option value="">Chọn chi nhánh</option>
                </select>
            </label>
            <label class="tf-label">
                Ngày đặt bàn
                <input class="tf-input" type="date" name="date" value="<?= staff_page_today() ?>" autocomplete="off">
            </label>
        </div>

        <p class="staff-dashboard__connection" data-staff-connection role="status"></p>

        <nav class="staff-tasks" aria-label="Việc cần xử lý">
            <?php foreach ($tasks as $key => [$href, $label]): ?>
                <a class="staff-task" href="<?= $href ?>" data-task="<?= $key ?>">
                    <strong data-count="<?= $key ?>">—</strong> <span><?= $label ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="staff-dashboard__metrics" data-staff-metrics>
            <?php foreach ($metrics as $heading => $counts): ?>
                <?php $isOrders = array_key_exists('open_order_count', $counts); ?>
                <?php $isTables = array_key_exists('table_counts.occupied', $counts); ?>
                <section class="tf-card staff-dashboard__metric staff-dashboard__metric--<?= $isOrders ? 'orders' : ($isTables ? 'tables' : 'reservations') ?>">
                    <h2><?= $heading ?></h2>
                    <?php // Hình minh họa trùng số liệu với danh sách bên dưới nên ẩn với trình đọc màn hình. ?>
                    <?php if ($isTables): ?>
                        <div class="staff-gauge" data-gauge aria-hidden="true">
                            <p><strong data-count="table_counts.occupied">—</strong><span>đang phục vụ</span></p>
                        </div>
                    <?php elseif (!$isOrders): ?>
                        <div class="staff-bar" aria-hidden="true">
                            <?php foreach (array_keys($counts) as $key): ?>
                                <i data-share="<?= $key ?>"></i>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <dl>
                        <?php foreach ($counts as $key => $label): ?>
                            <?php $state = explode('.', $key, 2)[1] ?? 'open'; ?>
                            <div class="staff-dashboard__metric-row">
                                <dt><span class="tf-status tf-status--<?= $state ?>"><?= $label ?></span></dt>
                                <dd data-count="<?= $key ?>">—</dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </section>
            <?php endforeach; ?>
            <a class="tf-card staff-shortcut" href="tables.php"><strong>Sơ đồ bàn</strong> Xem và đổi trạng thái bàn</a>
            <a class="tf-card staff-shortcut" href="menu.php"><strong>Thực đơn</strong> Xem món theo ẩm thực</a>
        </div>
    </main>
</body>
</html>


