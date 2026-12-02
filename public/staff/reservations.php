<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/staff_page.php';
$session = staff_page_session();
?>
<!doctype html>
<html lang="vi">
<head>
    <?php staff_page_head('Lượt đặt bàn', 'reservations', $session); ?>
</head>
<body>
    <main class="tf-container staff-dashboard" data-staff-management="reservations" data-role="<?= staff_page_escape($session['role']) ?>">
        <?php staff_page_header('Lượt đặt bàn', 'reservations', $session); ?>
        <p class="tf-alert tf-alert--error" data-staff-error role="alert" hidden></p>
        <p class="tf-alert tf-alert--success" data-staff-success role="status" hidden></p>

        <div class="tf-card staff-dashboard__filters staff-management__filters">
            <label class="tf-label">Chi nhánh
                <select class="tf-input" name="branch_id" disabled><option value="">Chọn chi nhánh</option></select>
            </label>
            <label class="tf-label">Ngày đặt bàn
                <input class="tf-input" type="date" name="date" value="<?= staff_page_today() ?>" autocomplete="off">
            </label>
            <label class="tf-label">Trạng thái
                <select class="tf-input" name="status">
                    <option value="">Tất cả trạng thái</option>
                    <option value="pending">Chờ xác nhận</option>
                    <option value="confirmed">Đã xác nhận</option>
                    <option value="checked_in">Đã check-in</option>
                    <option value="completed">Hoàn thành</option>
                    <option value="cancelled">Đã hủy</option>
                </select>
            </label>
            <label class="tf-label">Bàn
                <select class="tf-input" name="table_id" disabled><option value="">Tất cả bàn</option></select>
            </label>
        </div>
        <p class="staff-dashboard__connection" data-staff-connection role="status"></p>
        <section class="tf-card staff-reservation-list" data-staff-content aria-label="Danh sách lượt đặt bàn"></section>
    </main>
</body>
</html>
