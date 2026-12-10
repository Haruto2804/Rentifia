<?php

use App\Core\Config;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$registeredUsername = $_SESSION['registered_username'] ?? $_GET['username'] ?? '';
$registeredUsername = is_string($registeredUsername) ? $registeredUsername : '';
$successMessage = (string) ($_SESSION['flash_success'] ?? 'Tài khoản của bạn đã được khởi tạo thành công.');
unset($_SESSION['registered_username'], $_SESSION['flash_success']);

$authTitle = 'Đăng ký thành công';
$authIntro = $successMessage;
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

ob_start();
?>
<?php if ($registeredUsername !== ''): ?>
    <dl class="panel"><dt>Tên đăng nhập</dt><dd><?= $escape($registeredUsername) ?></dd></dl>
<?php endif; ?>
<div class="auth-actions">
    <a class="workspace-button" href="<?= $escape(Config::url('/app/Views/auth/login.php')) ?>">Đăng nhập ngay</a>
    <a class="secondary-button" href="<?= $escape(Config::url()) ?>">Về trang chủ</a>
</div>
<p class="auth-return" data-return-url="<?= $escape(Config::url()) ?>" hidden>
    Về trang chủ sau <span data-countdown>5</span> giây.
    <button class="secondary-button" type="button">Dừng lại</button>
</p>
<?php
$authContent = ob_get_clean();
require __DIR__ . '/../layouts/auth.php';
