<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/middleware/staff_auth.php';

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

$csrfToken = htmlspecialchars($_SESSION['staff_csrf_token'], ENT_QUOTES, 'UTF-8');
$role = htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8');
session_write_close();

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
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="staff-csrf" content="<?= $csrfToken ?>">
    <title>Tổng quan Staff | TableFlow</title>
    <link rel="stylesheet" href="../assets/css/common.css">
    <link rel="stylesheet" href="../assets/css/staff.css">
    <script defer src="../assets/js/api.js"></script>
    <script defer src="../assets/js/long-polling.js"></script>
    <script defer src="../assets/js/staff.js"></script>
</head>
<body>
    <main class="tf-container staff-dashboard" data-staff-dashboard data-role="<?= $role ?>">
        <header class="staff-dashboard__header">
            <h1>Tổng quan TableFlow</h1>
            <button type="button" class="tf-btn tf-btn--outline" data-staff-logout>Đăng xuất</button>
        </header>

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
                <input class="tf-input" type="date" name="date">
            </label>
        </div>

        <p class="staff-dashboard__connection" data-staff-connection role="status"></p>

        <div class="staff-dashboard__metrics" data-staff-metrics>
            <?php foreach ($metrics as $heading => $counts): ?>
                <?php $isOrders = array_key_exists('open_order_count', $counts); ?>
                <section class="tf-card staff-dashboard__metric<?= $isOrders ? ' staff-dashboard__metric--orders' : '' ?>">
                    <h2><?= $heading ?></h2>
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
        </div>
    </main>
</body>
</html>

