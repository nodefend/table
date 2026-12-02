<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/staff_page.php';
$session = staff_page_session();
$taxonomy = staff_menu_taxonomy();
?>
<!doctype html>
<html lang="vi">
<head>
    <?php staff_page_head('Thực đơn', 'menu', $session); ?>
</head>
<body>
    <main class="tf-container staff-dashboard" data-staff-catalog="menu" data-role="<?= staff_page_escape($session['role']) ?>">
        <?php staff_page_header('Thực đơn', 'menu', $session); ?>
        <p class="tf-alert tf-alert--error" data-staff-error role="alert" hidden></p>
        <p class="tf-alert tf-alert--success" data-staff-success role="status" hidden></p>
        <form class="tf-card staff-dashboard__filters staff-management__filters" data-menu-filters>
            <label class="tf-label">Loại món
                <select class="tf-input" name="category_id">
                    <option value="">Tất cả loại món</option>
                    <?php staff_menu_options($taxonomy['categories']); ?>
                </select>
            </label>
            <label class="tf-label">Nền ẩm thực
                <select class="tf-input" name="cuisine_id">
                    <option value="">Tất cả nền ẩm thực</option>
                    <?php staff_menu_options($taxonomy['cuisines']); ?>
                </select>
            </label>
            <label class="tf-label">Tên món
                <input class="tf-input" name="q" type="search" maxlength="150">
            </label>
            <button type="submit" class="tf-btn tf-btn--outline">Tìm món</button>
        </form>
        <p class="staff-dashboard__connection" data-staff-connection role="status"></p>
        <?php if ($session['role'] === 'admin'): ?>
            <form class="tf-card staff-catalog-form" data-menu-editor>
                <h2 data-menu-form-title>Thêm món</h2>
                <div class="staff-dashboard__filters staff-management__filters">
                    <label class="tf-label">Tên món
                        <input class="tf-input" name="name" maxlength="150" required>
                    </label>
                    <label class="tf-label">Loại món
                        <select class="tf-input" name="category_id" required>
                            <option value="">Chọn loại món</option>
                            <?php staff_menu_options($taxonomy['categories']); ?>
                        </select>
                    </label>
                    <label class="tf-label">Nền ẩm thực
                        <select class="tf-input" name="cuisine_id" required>
                            <option value="">Chọn nền ẩm thực</option>
                            <?php staff_menu_options($taxonomy['cuisines']); ?>
                        </select>
                    </label>
                    <label class="tf-label">Giá (VND)
                        <input class="tf-input" name="price" type="number" min="0" max="999999999999" step="1" required>
                    </label>
                    <label class="tf-label">Đường dẫn ảnh
                        <input class="tf-input" name="image_url" maxlength="255">
                    </label>
                    <label class="tf-label">Mô tả
                        <textarea class="tf-input" name="description" maxlength="500" rows="2"></textarea>
                    </label>
                </div>
                <label class="staff-checkbox"><input name="is_available" type="checkbox" checked> Đang bán</label>
                <div class="staff-management__actions">
                    <button type="submit" class="tf-btn">Lưu món</button>
                    <button type="button" class="tf-btn tf-btn--outline" data-menu-reset hidden>Hủy chỉnh sửa</button>
                </div>
            </form>
        <?php endif; ?>
        <section class="staff-catalog-list" data-staff-content aria-label="Danh sách món"></section>
    </main>
</body>
</html>
