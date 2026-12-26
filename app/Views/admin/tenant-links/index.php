<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/TenantLinkController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = TenantLinkController::linkTenant($_POST);
} else {
    $data = TenantLinkController::index();
}
if ($data === null) {
    return;
}
$url = $data['url'];
$errors = $data['errors'];
$tenantId = $data['tenantId'];
$userId = $data['userId'];
$profiles = $data['profiles'];
$unlinked = $data['unlinked'];
$accounts = $data['accounts'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

/* Chọn một hồ sơ cư dân và một tài khoản Tenant để gửi yêu cầu liên kết. */
?>

<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($errors): ?>
    <ul class="feedback feedback-error" role="alert"><?php foreach ($errors as $error): ?><li><?= $escape($error) ?></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if ($unlinked && $accounts): ?>
    <form class="panel management-form" method="post" action="<?= $escape($url) ?>">
        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
        <label for="link-profile">Hồ sơ cư dân</label>
        <select id="link-profile" name="tenant_id" required>
            <option value="">Chọn hồ sơ</option>
            <?php foreach ($unlinked as $profile): ?>
                <option value="<?= (int) $profile['id'] ?>"<?= $tenantId === (int) $profile['id'] ? ' selected' : '' ?>>
                    <?= $escape($profile['full_name'] ?? 'Chưa có tên') ?><?= $profile['cccd_tail'] ? $escape(' · CCCD ••••' . $profile['cccd_tail']) : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <label for="link-account">Tài khoản Tenant</label>
        <select id="link-account" name="user_id" required>
            <option value="">Chọn tài khoản</option>
            <?php foreach ($accounts as $account): ?>
                <option value="<?= (int) $account['id'] ?>"<?= $userId === (int) $account['id'] ? ' selected' : '' ?>>
                    <?= $escape($account['username'] . ($account['email'] ? ' · ' . $account['email'] : '')) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="workspace-button" type="submit">Liên kết tài khoản</button>
    </form>
<?php else: ?>
    <p class="panel"><?= !$unlinked ? 'Hiện không có hồ sơ nào cần liên kết.' : 'Chưa có tài khoản Tenant đang hoạt động và chưa liên kết.' ?></p>
<?php endif; ?>

<?php if ($profiles): ?>
    <div class="table-scroll">
        <table class="workspace-table">
            <thead><tr><th scope="col">Cư dân</th><th scope="col">CCCD</th><th scope="col">Tài khoản</th></tr></thead>
            <tbody>
                <?php foreach ($profiles as $profile): ?>
                    <tr>
                        <td><?= $escape($profile['full_name'] ?? 'Chưa có tên') ?></td>
                        <td><?= $profile['cccd_tail'] ? $escape('••••••••' . $profile['cccd_tail']) : 'Chưa nhập' ?></td>
                        <td><?= $escape($profile['username'] ?? 'Chưa liên kết') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
