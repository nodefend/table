<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/staff_page.php';
$session = staff_page_session();
$statuses = [
    'available' => 'Sẵn sàng', 'reserved' => 'Có lượt đặt', 'occupied' => 'Đang phục vụ',
    'cleaning' => 'Đang dọn', 'out_of_service' => 'Ngừng phục vụ',
];
?>
<!doctype html>
<html lang="vi">
<head>
    <?php staff_page_head('Sơ đồ bàn', 'tables', $session); ?>
</head>
<body>
    <main class="tf-container staff-dashboard" data-staff-management="tables" data-role="<?= staff_page_escape($session['role']) ?>">
        <?php staff_page_header('Sơ đồ bàn', 'tables', $session); ?>
        <p class="tf-alert tf-alert--error" data-staff-error role="alert" hidden></p>
        <p class="tf-alert tf-alert--success" data-staff-success role="status" hidden></p>

        <div class="tf-card staff-dashboard__filters staff-management__filters">
            <label class="tf-label">Chi nhánh
                <select class="tf-input" name="branch_id" disabled><option value="">Chọn chi nhánh</option></select>
            </label>
            <label class="tf-label">Khu vực
                <select class="tf-input" name="area_id" disabled><option value="">Tất cả khu vực</option></select>
            </label>
            <label class="tf-label">Thời điểm xem (giờ Việt Nam)
                <input class="tf-input" type="datetime-local" name="start_at">
            </label>
        </div>
        <p class="staff-dashboard__connection" data-staff-connection role="status"></p>
        <ul class="staff-status-list" aria-label="Chú thích sơ đồ bàn, chọn để làm nổi bật" data-status-filters>
            <?php foreach ($statuses as $status => $label): ?>
                <li><button type="button" class="tf-status tf-status--<?= $status ?>" data-status-filter="<?= $status ?>" aria-pressed="false">
                    <?= $label ?> <b data-status-count>0</b>
                </button></li>
            <?php endforeach; ?>
        </ul>
        <div class="staff-table-layout" data-staff-content>
            <div class="staff-floor-maps" data-staff-table-map></div>
            <aside class="tf-card staff-table-details" data-staff-table-details aria-label="Chi tiết bàn"></aside>
        </div>
    </main>
</body>
</html>
