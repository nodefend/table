<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/views/staff_page.php';
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="vi">
<head>
    <?php staff_page_head('Đăng nhập nhân viên', 'login'); ?>
</head>
<body>
    <main class="tf-container staff-login">
        <section class="tf-card staff-login__card" aria-labelledby="staff-login-title">
            <h1 id="staff-login-title">Đăng nhập TableFlow</h1>
            <p class="tf-muted">Dành cho nhân viên và quản trị viên nhà hàng.</p>
            <form method="post" class="staff-login__form" data-staff-login>
                <label class="tf-label" for="staff-username">Tên đăng nhập</label>
                <input class="tf-input" id="staff-username" name="username" autocomplete="username" maxlength="80" required>
                <label class="tf-label" for="staff-password">Mật khẩu</label>
                <input class="tf-input" id="staff-password" name="password" type="password" autocomplete="current-password" required>
                <p class="tf-alert tf-alert--error" data-staff-error role="alert" hidden></p>
                <button type="submit" class="tf-btn">Đăng nhập</button>
            </form>
            <noscript><p class="tf-error">Bật JavaScript để đăng nhập.</p></noscript>
        </section>
    </main>
</body>
</html>
