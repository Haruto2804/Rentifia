<?php

require_once __DIR__ . '/../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../Controllers/TenantController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = TenantController::updateProfile($_POST);
} else {
    $data = TenantController::profile();
}
if ($data === null) {
    return;
}
$profile = $data['profile'];
$values = $data['values'];
$errors = $data['errors'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../layouts/header.php';

/* Hiển thị hồ sơ cá nhân và chỉ mở các trường liên hệ được phép thay đổi. */
?>

<?php if ($profile === null): ?>
    <p class="panel">Chưa có hồ sơ cư dân khả dụng. Vui lòng liên hệ quản lý để kiểm tra liên kết với tài khoản.</p>
<?php else: ?>
    <p class="panel">Họ và tên <strong><?= $escape($profile['full_name'] ?? 'Chưa cập nhật') ?></strong></p>
    <?php if ($notice !== ''): ?>
        <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
    <?php endif; ?>
    <?php if (isset($errors['details'])): ?>
        <p class="feedback feedback-error" role="alert"><?= $escape($errors['details']) ?></p>
    <?php endif; ?>
    <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
    <form class="panel management-form" method="post">
        <h2>Thông tin liên hệ</h2>
        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
        <label for="profile-phone">Số điện thoại</label>
        <input id="profile-phone" name="phone" type="tel" autocomplete="tel" maxlength="24" value="<?= $escape($values['phone']) ?>">
        <?php if (isset($errors['phone'])): ?><p class="field-error" role="alert"><?= $escape($errors['phone']) ?></p><?php endif; ?>
        <label for="profile-email">Email liên hệ</label>
        <input id="profile-email" name="email" type="email" autocomplete="email" maxlength="100" value="<?= $escape($values['email']) ?>">
        <?php if (isset($errors['email'])): ?><p class="field-error" role="alert"><?= $escape($errors['email']) ?></p><?php endif; ?>
        <button class="workspace-button" type="submit">Lưu thông tin liên hệ</button>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
