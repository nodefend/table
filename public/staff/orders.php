<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/staff_page.php';
$session = staff_page_session();
$taxonomy = staff_menu_taxonomy();
$activeIds = static fn(array $rows): string => implode(',', array_column(
    array_filter($rows, static fn(array $row): bool => (bool)$row['is_active']),
    'id'
));
?>
<!doctype html>
<html lang="vi">
<head>
    <?php staff_page_head('Đơn gọi món', 'orders', $session); ?>
</head>
<body>
    <main class="tf-container staff-dashboard" data-staff-catalog="orders" data-role="<?= staff_page_escape($session['role']) ?>"
          data-active-categories="<?= staff_page_escape($activeIds($taxonomy['categories'])) ?>"
          data-active-cuisines="<?= staff_page_escape($activeIds($taxonomy['cuisines'])) ?>">
        <?php staff_page_header('Đơn gọi món', 'orders', $session); ?>
        <p class="tf-alert tf-alert--error" data-staff-error role="alert" hidden></p>
        <p class="tf-alert tf-alert--success" data-staff-success role="status" hidden></p>
        <div class="tf-card staff-dashboard__filters staff-management__filters" data-order-filters>
            <label class="tf-label">Chi nhánh
                <select class="tf-input" name="branch_id" disabled><option value="">Chọn chi nhánh</option></select>
            </label>
            <label class="tf-label">Bàn
                <select class="tf-input" name="table_id" disabled><option value="">Tất cả bàn</option></select>
            </label>
            <label class="tf-label">Lượt đặt
                <select class="tf-input" name="reservation_id" disabled><option value="">Tất cả lượt đặt</option></select>
            </label>
            <label class="tf-label">Trạng thái đơn
                <select class="tf-input" name="status">
                    <option value="">Tất cả trạng thái</option>
                    <option value="open">Đang mở</option>
                    <option value="completed">Hoàn thành</option>
                    <option value="cancelled">Đã hủy</option>
                </select>
            </label>
        </div>
        <p class="staff-dashboard__connection" data-staff-connection role="status"></p>
        <form class="tf-card staff-catalog-form" data-order-create>
            <h2>Tạo đơn gọi món</h2>
            <fieldset disabled>
                <label class="tf-label">Lượt đặt đã check-in
                    <select class="tf-input" name="reservation_id" required><option value="">Chọn lượt đặt</option></select>
                </label>
                <p class="tf-muted" data-order-context></p>
                <div class="staff-order-lines" data-order-lines></div>
                <div class="staff-management__actions">
                    <button class="tf-btn tf-btn--outline" type="button" data-order-add>Thêm dòng món</button>
                    <button class="tf-btn" type="submit">Tạo đơn</button>
                </div>
            </fieldset>
        </form>
        <section class="staff-catalog-list" data-staff-content aria-label="Danh sách đơn gọi món"></section>
    </main>
</body>
</html>
