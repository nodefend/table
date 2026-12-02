<?php
declare(strict_types=1);

require_once __DIR__ . '/staff_page.php';

// Khung chung cho mọi trang trong public/benchmark/.
// Cách dùng và phần TV1 cần viết: docs/BENCHMARK_PROTOCOL.md.

/**
 * Gọi đầu trang, trước mọi output. Yêu cầu đăng nhập Staff và đúng chi nhánh benchmark.
 * Cả ba phương pháp dùng hàm này để chi phí xác thực khi tải trang là như nhau.
 */
function bench_page_session(): array
{
    $user = staff_page_user('../staff/login.php');
    $token = $_SESSION['staff_csrf_token'];
    session_write_close();

    $config = require __DIR__ . '/../config/benchmark.php';
    $stmt = db()->prepare('SELECT id, name FROM branches WHERE branch_code = ? AND is_active = 1');
    $stmt->execute([$config['branch_code']]);
    $branch = $stmt->fetch();
    if (!$branch) {
        throw new RuntimeException('Benchmark branch not found');
    }
    try {
        $branchId = staff_require_branch($user, (string)$branch['id']);
    } catch (ApiException $error) {
        if ($error->status !== 403) {
            throw $error;
        }
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>TableFlow</title></head><body><p>'
            . 'Tài khoản này không thuộc chi nhánh dùng để benchmark.</p></body></html>';
        exit;
    }

    $config['branch_id'] = $branchId;
    // Trang điều khiển ghi dữ liệu thật qua PATCH, nên chỉ cho chạy trên DB dành riêng.
    $config['safe_database'] = preg_match('/_(bench|test)$/D', tf_config('DB_NAME')) === 1;
    return [
        'config' => $config,
        'branch_name' => $branch['name'],
        'csrf_token' => $token,
    ];
}

/** @param string[] $scripts tên file trong public/assets/js/benchmark/, nạp sau bench-core.js */
function bench_page_head(string $title, array $session, array $scripts, bool $canWrite = false): void
{
    $json = json_encode($session['config'],
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
    ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($canWrite): ?>
        <meta name="staff-csrf" content="<?= staff_page_escape($session['csrf_token']) ?>">
    <?php endif; ?>
    <title><?= staff_page_escape($title) ?> | TableFlow Benchmark</title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="../assets/css/common.css">
    <link rel="stylesheet" href="../assets/css/benchmark/benchmark.css">
    <script type="application/json" id="bench-config"><?= $json ?></script>
    <script defer src="../assets/js/api.js"></script>
    <script defer src="../assets/js/benchmark/bench-core.js"></script>
    <?php foreach ($scripts as $script): ?>
        <script defer src="../assets/js/benchmark/<?= staff_page_escape($script) ?>"></script>
    <?php endforeach; ?>
    <?php
}

/**
 * Phần thân giống nhau của ba trang quan sát.
 * $tables: chỉ Reload truyền vào (HTML do PHP sinh). $action: nhãn nút của Reload/Fetch.
 */
function bench_observer_body(string $title, array $session, array $tables = [], string $action = ''): void
{
    ?>
    <main class="tf-container bench-page" data-bench-observer>
        <h1><?= staff_page_escape($title) ?></h1>
        <p><?= staff_page_escape($session['branch_name']) ?> · <span data-bench-connection role="status">Đang khởi tạo</span></p>
        <p class="tf-alert tf-alert--error" data-bench-error role="alert" hidden></p>
        <div class="bench-tools">
            <label class="tf-label">Ô kiểm tra giữ trạng thái
                <input class="tf-input" data-bench-probe autocomplete="off">
            </label>
            <?php if ($action !== ''): ?>
                <button type="button" class="tf-btn" data-bench-action><?= staff_page_escape($action) ?></button>
            <?php endif; ?>
        </div>
        <dl class="bench-facts" data-bench-facts></dl>
        <ul class="bench-list" data-bench-list aria-label="Danh sách bàn"><?php bench_render_tables($tables); ?></ul>
    </main>
    <?php
}

/**
 * Sinh đúng markup mà createCard() trong bench-core.js sinh ra, không có khoảng trắng thừa.
 * Sửa một bên thì phải sửa bên kia; tests/staff/benchmark_e2e.py so sánh hai kết quả.
 */
function bench_render_tables(array $tables): void
{
    $labels = [
        'available' => 'Sẵn sàng', 'reserved' => 'Có lượt đặt', 'occupied' => 'Đang phục vụ',
        'cleaning' => 'Đang dọn', 'out_of_service' => 'Ngừng phục vụ',
    ];
    foreach ($tables as $table) {
        $status = $table['display_status'];
        $fee = (int)$table['vip_rate'];
        echo '<li class="tf-card bench-table" data-table-id="', (int)$table['id'],
            '" data-status="', staff_page_escape($status), '">',
            '<strong data-field="number">', staff_page_escape($table['table_number']), '</strong>',
            '<span data-field="area">', staff_page_escape($table['area_name']), '</span>',
            '<span data-field="capacity">', (int)$table['capacity'], ' chỗ</span>',
            '<span data-field="fee">', $fee > 0 ? "Phụ phí $fee%" : 'Không phụ phí', '</span>',
            '<span data-field="status" class="tf-status tf-status--', staff_page_escape($status), '">',
            staff_page_escape($labels[$status]), '</span></li>';
    }
}
