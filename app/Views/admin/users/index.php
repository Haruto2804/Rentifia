<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/StaffAccountController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = StaffAccountController::createStaff($_POST);
} else {
    $data = StaffAccountController::index();
}
if ($data === null) {
    return;
}
$staffUrl = $data['staffUrl'];
$token = $data['token'];
$notice = $data['notice'];
$errors = $data['errors'];
$values = $data['values'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';
?>
<p><a href="<?= $escape(url('/admin/tenant-links/index.php')) ?>">Liên kết tài khoản cư dân</a></p>
<?php /* Form cấp tài khoản hiển thị giá trị còn hợp lệ và báo lỗi ở trường cần sửa. */ if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($errors): ?>
    <ul class="feedback feedback-error" role="alert">
        <?php foreach ($errors as $error): ?>
            <li><?= $escape($error) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<form class="panel account-form" method="post" action="<?= $escape($staffUrl) ?>">
    <input type="hidden" name="csrf_token" value="<?= $escape($token) ?>">
    <label for="staff-username">Tên đăng nhập</label>
    <input id="staff-username" name="username" autocomplete="username" required minlength="3" maxlength="20"
        pattern="[a-zA-Z0-9_]+" value="<?= $escape($values['username']) ?>">

    <label for="staff-email">Email</label>
    <input id="staff-email" name="email" type="email" autocomplete="email" required maxlength="100"
        value="<?= $escape($values['email']) ?>">

    <label for="staff-role">Vai trò</label>
    <select id="staff-role" name="role" required>
        <option value="manager"<?= $values['role'] === 'manager' ? ' selected' : '' ?>>Manager</option>
        <option value="admin"<?= $values['role'] === 'admin' ? ' selected' : '' ?>>Admin</option>
    </select>

    <label for="staff-password">Mật khẩu</label>
    <input id="staff-password" name="password" type="password" autocomplete="new-password" required minlength="8"
        maxlength="72" aria-describedby="password-help">
    <small id="password-help">Tối thiểu 8 ký tự, gồm chữ cái và chữ số.</small>

    <button type="submit">Cấp tài khoản</button>
</form>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
