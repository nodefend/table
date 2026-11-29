<?php
declare(strict_types=1);

require_once __DIR__ . '/../middleware/staff_auth.php';

function staff_page_session(): array
{
    header('Cache-Control: no-store');
    try {
        $user = staff_require_user();
    } catch (ApiException $error) {
        if ($error->status !== 401) {
            throw $error;
        }
        header('Location: login.php');
        exit;
    }

    $token = $_SESSION['staff_csrf_token'];
    session_write_close();
    return ['role' => $user['role'], 'csrf_token' => $token];
}

function staff_page_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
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
    <script defer src="../assets/js/api.js"></script>
    <?php if ($page === 'dashboard'): ?>
        <script defer src="../assets/js/staff/long-polling.js"></script>
    <?php elseif ($page === 'tables' || $page === 'reservations'): ?>
        <script defer src="../assets/js/staff/staff-management.js"></script>
    <?php elseif ($page === 'menu' || $page === 'orders'): ?>
        <script defer src="../assets/js/staff/staff-catalog.js"></script>
    <?php endif; ?>
    <script defer src="../assets/js/staff/staff.js"></script>
    <?php
}

function staff_page_header(string $title, string $current): void
{
    $pages = [
        'dashboard' => 'Tổng quan', 'tables' => 'Sơ đồ bàn', 'reservations' => 'Lượt đặt bàn',
        'menu' => 'Thực đơn', 'orders' => 'Đơn gọi món',
    ];
    ?>
    <header class="staff-dashboard__header">
        <h1><?= staff_page_escape($title) ?></h1>
        <button type="button" class="tf-btn tf-btn--outline" data-staff-logout>Đăng xuất</button>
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



