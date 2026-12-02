<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/benchmark_page.php';
$session = bench_page_session();
$config = $session['config'];
$methods = ['reload' => 'Full-Page Reload', 'fetch' => 'AJAX Fetch', 'long_polling' => 'Long Polling'];
$files = ['reload' => 'reload.php', 'fetch' => 'fetch.php', 'long_polling' => 'long-polling.php'];
?>
<!doctype html>
<html lang="vi">
<head>
    <?php bench_page_head('Điều khiển', $session, ['control.js'], true); ?>
</head>
<body>
    <main class="tf-container bench-page">
        <h1>Điều khiển benchmark</h1>
        <p><?= staff_page_escape($session['branch_name']) ?> · bàn <?= staff_page_escape($config['table_number']) ?> ·
            <?= staff_page_escape($config['from_status']) ?> → <?= staff_page_escape($config['to_status']) ?></p>
        <p class="tf-alert tf-alert--error" data-bench-error role="alert" hidden></p>
        <?php if (!$config['official_enabled']): ?>
            <p class="tf-alert">Chế độ chạy thử. Số liệu ở chế độ này không được đưa vào báo cáo.</p>
        <?php endif; ?>

        <section class="tf-card">
            <h2>Trang quan sát</h2>
            <ul>
                <?php foreach ($methods as $method => $label): ?>
                    <li><?php if (is_file(__DIR__ . '/' . $files[$method])): ?>
                            <a href="<?= $files[$method] ?>" target="_blank" rel="noopener"><?= $label ?></a>
                        <?php else: ?>
                            <?= $label ?>: chưa triển khai
                        <?php endif; ?>
                        · <span data-ready="<?= $method ?>">chưa mở</span></li>
                <?php endforeach; ?>
            </ul>
            <p class="tf-help">Mở trang quan sát ở cửa sổ riêng, đặt cạnh cửa sổ này để cả hai cùng hiện.</p>
        </section>

        <form class="tf-card bench-form" data-bench-form>
            <label class="tf-label">Phương pháp
                <select class="tf-input" name="method">
                    <?php foreach ($methods as $method => $label): ?>
                        <option value="<?= $method ?>"<?= is_file(__DIR__ . '/' . $files[$method]) ? '' : ' disabled' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="tf-label">Nhóm
                <select class="tf-input" name="group">
                    <option value="A">A: chi phí và độ trễ một lần cập nhật</option>
                    <option value="B2">B2: cửa sổ có một thay đổi</option>
                    <option value="B3">B3: cửa sổ không thay đổi</option>
                </select>
            </label>
            <label class="tf-label">Giai đoạn
                <select class="tf-input" name="phase">
                    <option value="trial">Chạy thử</option>
                    <option value="warmup"<?= $config['official_enabled'] ? '' : ' disabled' ?>>Warm-up</option>
                    <option value="measure"<?= $config['official_enabled'] ? '' : ' disabled' ?>>Đo chính thức</option>
                </select>
            </label>
            <label class="tf-label">Khối
                <select class="tf-input" name="block">
                    <?php foreach ($config['block_order'] as $index => $order): ?>
                        <option value="<?= $index + 1 ?>"><?= $index + 1 ?>: <?= staff_page_escape(implode(' → ', $order)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="tf-label">Số lần
                <input class="tf-input" type="number" name="count" min="1" max="100" value="1" required>
            </label>
            <label class="tf-label">Người đo
                <input class="tf-input" name="operator" maxlength="40" required>
            </label>
            <label class="tf-label">Commit
                <input class="tf-input" name="commit_hash" maxlength="40" pattern="[0-9a-f]{7,40}" placeholder="git rev-parse --short HEAD" required>
            </label>
            <label class="tf-label">Cache
                <select class="tf-input" name="cache"><option>warm</option><option>cold</option></select>
            </label>
            <label class="tf-label">Mạng
                <input class="tf-input" name="network" maxlength="40" value="localhost" required>
            </label>
            <div class="bench-tools">
                <button class="tf-btn" data-start>Bắt đầu</button>
                <button type="button" class="tf-btn tf-btn--outline" data-stop disabled>Dừng sau mẫu này</button>
            </div>
        </form>

        <section class="tf-card">
            <h2>Kết quả</h2>
            <p role="status" data-status>Chưa chạy.</p>
            <dl class="bench-facts" data-bench-facts></dl>
            <ol class="bench-log" data-log></ol>
            <div class="bench-tools">
                <button type="button" class="tf-btn tf-btn--outline" data-export>Tải CSV</button>
                <button type="button" class="tf-btn tf-btn--outline" data-restore>Khôi phục bàn về trạng thái đầu</button>
                <button type="button" class="tf-btn tf-btn--outline" data-clear>Xóa kết quả trên trang</button>
            </div>
        </section>
    </main>
</body>
</html>
