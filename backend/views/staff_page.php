<?php
declare(strict_types=1);

require_once __DIR__ . '/../middleware/staff_auth.php';

// Gọi đầu mọi trang HTML Staff, trước khi in bất kỳ nội dung nào.
function staff_page_bootstrap(): void
{
    // XAMPP bật display_errors mặc định; trang không được lộ đường dẫn file hay SQL.
    ini_set('display_errors', '0');
    set_exception_handler(static function (Throwable $error): void {
        error_log(sprintf('TableFlow page failure: %s at %s:%d',
            get_class($error), $error->getFile(), $error->getLine()));
        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>TableFlow</title></head>'
            . '<body><p>Hệ thống tạm thời không khả dụng. Vui lòng thử lại sau.</p></body></html>';
    });
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    // Không cho trang khác nhúng trang Staff vào iframe (chống clickjacking).
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: frame-ancestors 'none'");
}

// Trang cần đăng nhập: trả user, hoặc chuyển về login.php khi chưa có phiên.
// $loginUrl là đường dẫn tương đối từ trang gọi, vì trang benchmark nằm ngoài thư mục staff/.
function staff_page_user(string $loginUrl = 'login.php'): array
{
    staff_page_bootstrap();
    try {
        return staff_require_user();
    } catch (ApiException $error) {
        if ($error->status !== 401) {
            throw $error;
        }
        header('Location: ' . $loginUrl);
        exit;
    }
}

function staff_page_session(): array
{
    $user = staff_page_user();
    $token = $_SESSION['staff_csrf_token'];
    session_write_close();
    // user_id chỉ dùng làm khóa lưu thông báo trong sessionStorage; quyền vẫn kiểm tra ở server.
    return [
        'user_id' => $user['id'],
        'display_name' => $user['display_name'],
        'role' => $user['role'],
        'csrf_token' => $token,
    ];
}

function staff_page_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// Giá trị mặc định của bộ lọc ngày, theo giờ Việt Nam.
function staff_page_today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
}

function staff_page_head(string $title, string $page, ?array $session = null): void
{
    ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($session !== null): ?>
        <meta name="staff-csrf" content="<?= staff_page_escape($session['csrf_token']) ?>">
    <?php endif; ?>
    <title><?= staff_page_escape($title) ?> | TableFlow</title>
    <link rel="stylesheet" href="../assets/css/common.css">
    <link rel="stylesheet" href="../assets/css/staff/staff.css">
    <?php if ($session !== null): ?>
        <?php // Phải nội tuyến: đặt trong file CSS ngoài thì lúc được lúc không. login.php không có thẻ này. ?>
        <style data-staff-motion>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>
    <?php endif; ?>
    <?php if ($page === 'tables'): ?>
        <link rel="stylesheet" href="../assets/css/staff/staff-floor.css">
    <?php endif; ?>
    <script defer src="../assets/js/api.js"></script>
    <?php if ($page === 'dashboard'): ?>
        <script defer src="../assets/js/staff/long-polling.js"></script>
    <?php elseif ($page === 'tables' || $page === 'reservations'): ?>
        <script defer src="../assets/js/staff/staff-management.js"></script>
    <?php elseif ($page === 'menu' || $page === 'orders'): ?>
        <script defer src="../assets/js/staff/staff-catalog.js"></script>
    <?php endif; ?>
    <?php if ($session !== null): ?>
        <script defer src="../assets/js/staff/staff-notifications.js"></script>
    <?php endif; ?>
    <script defer src="../assets/js/staff/staff.js"></script>
    <?php
}

// Header chung cho mọi trang đã đăng nhập: tiêu đề, thông báo, đăng xuất và thanh điều hướng.
// Các data-* khớp với selector trong staff-notifications.js.
function staff_page_header(string $title, string $current, array $session): void
{
    $pages = [
        'dashboard' => 'Tổng quan', 'tables' => 'Sơ đồ bàn', 'reservations' => 'Lượt đặt bàn',
        'menu' => 'Thực đơn', 'orders' => 'Đơn gọi món',
    ];
    ?>
    <header class="staff-dashboard__header">
        <h1><?= staff_page_escape($title) ?></h1>
        <div class="staff-header__actions">
            <span class="tf-muted"><?= staff_page_escape($session['display_name']) ?></span>
            <details class="staff-notifications" data-staff-notifications data-user-id="<?= (int)$session['user_id'] ?>">
                <summary class="tf-btn tf-btn--outline">
                    Thông báo
                    <span class="staff-notifications__count" data-notification-count hidden>0</span>
                </summary>
                <div class="tf-card staff-notifications__panel">
                    <button type="button" class="tf-btn tf-btn--outline" data-notifications-read disabled>Đánh dấu tất cả đã đọc</button>
                    <p class="tf-empty" data-notifications-empty>Chọn chi nhánh để xem thông báo.</p>
                    <ul class="staff-notifications__list" data-notifications-list aria-label="Danh sách thông báo"></ul>
                </div>
            </details>
            <p class="tf-sr-only" data-notifications-status role="status" aria-live="polite"></p>
            <button type="button" class="tf-btn tf-btn--outline" data-staff-logout>Đăng xuất</button>
        </div>
    </header>
    <nav class="staff-nav" aria-label="Quản lý nhà hàng">
        <?php foreach ($pages as $page => $label): ?>
            <a href="<?= $page ?>.php"<?= $current === $page ? ' aria-current="page"' : '' ?>>
                <?= $label ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php
}

function staff_menu_taxonomy(): array
{
    return [
        'categories' => db()->query('SELECT id, name, is_active FROM menu_categories ORDER BY name')->fetchAll(),
        'cuisines' => db()->query('SELECT id, name, is_active FROM cuisines ORDER BY name')->fetchAll(),
    ];
}

function staff_menu_options(array $rows): void
{
    foreach ($rows as $row) {
        ?>
        <option value="<?= (int)$row['id'] ?>"><?= staff_page_escape($row['name']) ?></option>
        <?php
    }
}
