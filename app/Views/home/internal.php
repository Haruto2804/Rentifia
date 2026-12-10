<?php

use App\Core\Config;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$roles = [
    'admin' => ['Chủ trọ', 'Tòa nhà, doanh thu và đối soát SePay'],
    'manager' => ['Quản lý', 'Phòng, hợp đồng, điện nước và hóa đơn'],
    'tenant' => ['Khách thuê', 'Hóa đơn, thanh toán và phản ánh'],
];

if (!$isLoggedIn) {
    $errorMessage = (string) ($_SESSION['flash_error'] ?? '');
    $successMessage = (string) ($_SESSION['flash_success'] ?? '');
    unset($_SESSION['flash_error'], $_SESSION['flash_success']);
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rentifia | Cổng quản lý nhà trọ</title>
    <link rel="stylesheet" href="<?= $escape(Config::assetUrl('css/workspace.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(Config::assetUrl('css/auth.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(Config::assetUrl('css/internal-home.css')) ?>">
    <script src="<?= $escape(Config::assetUrl('js/auth.js')) ?>" defer></script>
</head>
<body class="entry-page">
    <header class="entry-header">
        <a class="brand" href="<?= $escape(Config::url()) ?>">Rentifia</a>
        <?php if ($isLoggedIn): ?>
            <a class="entry-header-link" href="<?= $escape(Config::url('/app/Views/auth/logout.php')) ?>">Đăng xuất</a>
        <?php endif; ?>
    </header>

    <main class="entry-content">
        <section class="entry-intro" aria-labelledby="home-title">
            <p class="entry-context">Cổng làm việc nội bộ</p>
            <h1 id="home-title">Quản lý<br> nhà trọ</h1>
            <p class="entry-description">Theo dõi phòng, hợp đồng, điện nước và tiền thuê trong cùng một hệ thống.</p>
            <dl class="entry-roles" aria-label="Chức năng theo vai trò">
                <?php foreach ($roles as [$label, $description]): ?>
                    <div>
                        <dt><?= $escape($label) ?></dt>
                        <dd><?= $escape($description) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </section>

        <section class="entry-panel" aria-labelledby="entry-action">
            <?php if ($isLoggedIn): ?>
                <h2 id="entry-action"><?= $escape($currentUsername) ?></h2>
                <p class="entry-panel-intro">Bạn đang đăng nhập với vai trò <?= $escape($roles[$currentRole][0]) ?>.</p>
                <a class="workspace-button entry-continue" href="<?= $escape($dashboardUrl) ?>">Vào bảng điều khiển <span aria-hidden="true">→</span></a>
            <?php else: ?>
                <h2 id="entry-action">Đăng nhập</h2>
                <p class="entry-panel-intro">Tiếp tục vào khu vực làm việc của bạn.</p>

                <?php if ($errorMessage !== ''): ?>
                    <p class="feedback feedback-error" role="alert"><?= $escape($errorMessage) ?></p>
                <?php endif; ?>
                <?php if ($successMessage !== ''): ?>
                    <p class="feedback feedback-success" role="status"><?= $escape($successMessage) ?></p>
                <?php endif; ?>

                <form class="auth-form" action="<?= $escape(Config::url('/app/Views/auth/login.php')) ?>" method="post">
                    <input type="hidden" name="action" value="login">
                    <div class="auth-field">
                        <label for="username">Tên đăng nhập hoặc email</label>
                        <input id="username" name="username" type="text" autocomplete="username" autocapitalize="none" required>
                    </div>
                    <div class="auth-field">
                        <label for="password">Mật khẩu</label>
                        <div class="auth-password">
                            <input id="password" name="password" type="password" autocomplete="current-password" required>
                            <button type="button" data-password="password" aria-label="Hiện mật khẩu" aria-controls="password" aria-pressed="false" hidden>Hiện</button>
                        </div>
                    </div>
                    <button class="workspace-button entry-continue" type="submit">Đăng nhập <span aria-hidden="true">→</span></button>
                </form>
                <p class="auth-switch">Chưa có tài khoản? <a href="<?= $escape(Config::url('/app/Views/auth/register.php')) ?>">Đăng ký</a></p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
