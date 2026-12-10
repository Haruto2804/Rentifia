<?php

use App\Controllers\Auth\AuthController;
use App\Core\Config;
use App\Middlewares\AuthMiddleware;

require_once __DIR__ . '/../../Controllers/Auth/AuthController.php';
require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';

AuthMiddleware::requireGuest();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register') {
    (new AuthController())->initiateRegister();
}

$errorMessage = (string) ($_SESSION['flash_error'] ?? '');
$successMessage = (string) ($_SESSION['flash_success'] ?? '');
$oldInput = $_SESSION['old_input'] ?? [];
unset($_SESSION['flash_error'], $_SESSION['flash_success'], $_SESSION['old_input']);

$authTitle = 'Tạo tài khoản';
$authIntro = 'Nhập thông tin tài khoản. Rentifia sẽ gửi mã xác thực qua email.';
$authStep = 'Bước 1 / 2';
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

ob_start();
?>
<?php if ($errorMessage !== ''): ?>
    <p class="feedback feedback-error" role="alert"><?= $escape($errorMessage) ?></p>
<?php endif; ?>
<?php if ($successMessage !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($successMessage) ?></p>
<?php endif; ?>
<form class="auth-form" action="<?= $escape(Config::url('/app/Views/auth/register.php')) ?>" method="post">
    <input type="hidden" name="action" value="register">
    <div class="auth-field">
        <label for="username">Tên đăng nhập</label>
        <input id="username" name="username" type="text" value="<?= $escape((string) ($oldInput['username'] ?? '')) ?>" autocomplete="username" autocapitalize="none" minlength="3" maxlength="20" pattern="[A-Za-z0-9_]{3,20}" aria-describedby="username-help" required>
        <small id="username-help">Từ 3 đến 20 ký tự. Dùng chữ cái, chữ số hoặc dấu gạch dưới.</small>
    </div>
    <div class="auth-field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="<?= $escape((string) ($oldInput['email'] ?? '')) ?>" autocomplete="email" required>
    </div>
    <div class="auth-field">
        <label for="password">Mật khẩu</label>
        <div class="auth-password">
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,}" aria-describedby="password-help" required>
            <button type="button" data-password="password" aria-label="Hiện mật khẩu" aria-controls="password" aria-pressed="false" hidden>Hiện</button>
        </div>
        <small id="password-help">Ít nhất 8 ký tự, gồm chữ cái và chữ số.</small>
    </div>
    <div class="auth-field">
        <label for="confirm_password">Nhập lại mật khẩu</label>
        <div class="auth-password">
            <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" data-confirm-password="password" required>
            <button type="button" data-password="confirm_password" aria-label="Hiện mật khẩu xác nhận" aria-controls="confirm_password" aria-pressed="false" hidden>Hiện</button>
        </div>
    </div>
    <label class="auth-check"><input type="checkbox" name="terms" required> Tôi đồng ý với Điều khoản dịch vụ và Chính sách bảo mật của Rentifia.</label>
    <button class="workspace-button" type="submit">Gửi mã xác thực</button>
</form>
<p class="auth-switch">Đã có tài khoản? <a href="<?= $escape(Config::url('/app/Views/auth/login.php')) ?>">Đăng nhập</a></p>
<?php
$authContent = ob_get_clean();
require __DIR__ . '/../layouts/auth.php';
