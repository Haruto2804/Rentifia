<?php

// Cổng vào WAMP và đường dẫn tới tác vụ dành cho tài khoản đang đăng nhập.

use App\Core\Config;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$roles = [
    'admin' => ['Chủ trọ', 'Quản lý tòa nhà, tài khoản nhận tiền và đối soát phiếu thu.'],
    'manager' => ['Quản lý', 'Quản lý hợp đồng, chốt điện nước và phát hành hóa đơn.'],
    'tenant' => ['Khách thuê', 'Xem hóa đơn, thông tin chuyển khoản và gửi phản ánh.'],
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rentifia | Cổng quản lý nhà trọ</title>
    <link rel="stylesheet" href="<?= $escape(Config::url('/assets/css/workspace.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(Config::url('/assets/css/internal-home.css')) ?>">
</head>
<body>
    <header class="site-header home-header">
        <a class="brand" href="<?= $escape(Config::url()) ?>">Rentifia</a>
        <?php if ($isLoggedIn): ?>
            <div class="home-account">
                <span><?= $escape($currentUsername) ?></span>
                <a href="<?= $escape(Config::url('/app/Views/auth/logout.php')) ?>">Đăng xuất</a>
            </div>
        <?php endif; ?>
    </header>

    <main class="home-content">
        <section class="home-hero" aria-labelledby="home-title">
            <div class="home-intro">
                <h1 id="home-title">Cổng quản&nbsp;lý nhà&nbsp;trọ</h1>
                <?php if ($isLoggedIn): ?>
                    <p>Bạn đang đăng nhập với vai trò <strong><?= $escape($roles[$currentRole][0]) ?></strong>.</p>
                <?php else: ?>
                    <p>Dùng tài khoản Rentifia để mở khu vực làm việc của bạn.</p>
                <?php endif; ?>
                <a class="workspace-button" href="<?= $escape($dashboardUrl) ?>">
                    <?= $isLoggedIn ? 'Vào bảng điều khiển' : 'Đăng nhập' ?>
                </a>
            </div>
            <div class="home-photo">
                <img src="<?= $escape(Config::url('/assets/images/login_banner.jpg')) ?>" alt="" width="896" height="1200">
            </div>
        </section>

        <?php if (!$isLoggedIn): ?>
            <section class="home-roles" aria-labelledby="roles-title">
                <h2 id="roles-title">Chức năng theo vai trò</h2>
                <dl>
                    <?php foreach ($roles as [$label, $description]): ?>
                        <div>
                            <dt><?= $escape($label) ?></dt>
                            <dd><?= $escape($description) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
