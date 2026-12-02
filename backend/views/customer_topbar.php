<?php
declare(strict_types=1);

$customerLinks = [
    'index.php' => 'Đặt bàn',
    'menu.php' => 'Thực đơn',
    'lookup.php' => 'Tra cứu đặt bàn',
];
?>
<header class="tf-topbar customer-shared-topbar">
    <div class="tf-topbar__inner">
        <a href="index.php" class="tf-brand" aria-label="TableFlow - Trang đặt bàn">TableFlow.</a>
        <nav class="tf-topbar__nav" aria-label="Điều hướng khách hàng">
            <?php foreach ($customerLinks as $page => $label): ?>
                <a href="<?= $page ?>" class="tf-topbar__link<?= $page === $customerPage ? ' is-active' : '' ?>"<?= $page === $customerPage ? ' aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
            <a href="login.php" class="tf-topbar__link">Đăng nhập</a>
        </nav>
    </div>
</header>
