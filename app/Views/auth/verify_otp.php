<?php

use App\Controllers\Auth\AuthController;
use App\Core\Config;
use App\Middlewares\AuthMiddleware;

require_once __DIR__ . '/../../Controllers/Auth/AuthController.php';
require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';

AuthMiddleware::requireGuest();
if (empty($_SESSION['pending_register']) || empty($_SESSION['register_otp'])) {
    header('Location: ' . Config::url('/app/Views/auth/register.php'));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $authController = new AuthController();
    if ($action === 'verify_otp') {
        $authController->verifyOtp();
    } elseif ($action === 'resend_otp') {
        $authController->resendOtp();
    }
}

$pendingEmail = (string) ($_SESSION['pending_register']['email'] ?? '');
$waitSeconds = max(0, (int) ($_SESSION['register_otp']['last_sent_at'] ?? 0) + 60 - time());
$errorMessage = (string) ($_SESSION['flash_error'] ?? '');
$infoMessage = (string) ($_SESSION['flash_info'] ?? '');
unset($_SESSION['flash_error'], $_SESSION['flash_info']);

$authTitle = 'Xác thực email';
$authIntro = 'Nhập mã 6 chữ số đã được gửi tới email của bạn.';
$authStep = 'Bước 2 / 2';
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$otpUrl = Config::url('/app/Views/auth/verify_otp.php');

ob_start();
?>
<p class="auth-address"><strong><?= $escape($pendingEmail) ?></strong> <a href="<?= $escape(Config::url('/app/Views/auth/register.php')) ?>">Đổi email</a></p>
<?php if ($errorMessage !== ''): ?>
    <p class="feedback feedback-error" role="alert"><?= $escape($errorMessage) ?></p>
<?php endif; ?>
<?php if ($infoMessage !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($infoMessage) ?></p>
<?php endif; ?>
<form class="auth-form" action="<?= $escape($otpUrl) ?>" method="post">
    <input type="hidden" name="action" value="verify_otp">
    <div class="auth-field">
        <label for="otp">Mã OTP</label>
        <input class="auth-otp" id="otp" name="otp" type="text" inputmode="numeric" autocomplete="one-time-code" minlength="6" maxlength="6" pattern="[0-9]{6}" required>
    </div>
    <button class="workspace-button" type="submit">Xác thực và tạo tài khoản</button>
</form>
<form class="auth-resend" action="<?= $escape($otpUrl) ?>" method="post">
    <input type="hidden" name="action" value="resend_otp">
    <span class="auth-note">Mã có hiệu lực 5 phút kể từ lúc gửi.</span>
    <button class="secondary-button" type="submit" data-resend-seconds="<?= $waitSeconds ?>">Gửi lại mã</button>
</form>
<?php
$authContent = ob_get_clean();
require __DIR__ . '/../layouts/auth.php';
