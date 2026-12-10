<?php

use App\Core\Config;
use App\Middlewares\AuthMiddleware;

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';

$user = AuthMiddleware::currentUser();
$dashboardUrl = $user === null ? null : AuthMiddleware::dashboardUrl($user->getRole());
http_response_code($user !== null ? 403 : 401);

$authTitle = $user !== null ? 'Trang này cần quyền truy cập' : 'Vui lòng đăng nhập';
$authIntro = $user !== null
    ? 'Hãy về bảng điều khiển để tiếp tục trong phạm vi tài khoản của bạn.'
    : 'Đăng nhập bằng tài khoản Rentifia để vào hệ thống.';
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

ob_start();
?>
<div class="auth-actions">
    <?php if ($dashboardUrl !== null): ?>
        <a class="workspace-button" href="<?= $escape($dashboardUrl) ?>">Về bảng điều khiển</a>
        <a class="secondary-button" href="<?= $escape(Config::url('/app/Views/auth/logout.php')) ?>">Đăng xuất</a>
    <?php else: ?>
        <a class="workspace-button" href="<?= $escape(Config::url('/app/Views/auth/login.php')) ?>">Đăng nhập</a>
    <?php endif; ?>
</div>
<?php
$authContent = ob_get_clean();
require __DIR__ . '/layouts/auth.php';
