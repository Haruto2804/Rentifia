<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/TenantController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = TenantController::saveTenant($_GET, $_POST, $_FILES);
} else {
    $data = TenantController::edit($_GET);
}
if ($data === null) {
    return;
}
$buildingId = $data['buildingId'];
$building = $data['building'];
$id = $data['id'];
$resident = $data['resident'];
$values = $data['values'];
$listUrl = $data['listUrl'];
$errors = $data['errors'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Nhập hồ sơ, thông tin liên hệ và tệp giấy tờ của cư dân trong tòa đang thao tác.

$fields = [
    'full_name' => ['Họ và tên', 'text', 100, true],
    'cccd' => ['CCCD', 'text', 12, true],
    'phone' => ['Số điện thoại', 'tel', 24, false],
    'email' => ['Email liên hệ', 'email', 100, false],
    'hometown' => ['Quê quán', 'text', 100, false],
];
?>
<p><a href="<?= $escape($listUrl) ?>">Về hồ sơ cư dân</a></p>
<p><?= $escape($building['name'] ?? 'Tòa nhà') ?></p>
<?php if (isset($errors['details'])): ?>
    <p class="feedback feedback-error" role="alert"><?= $escape($errors['details']) ?></p>
<?php endif; ?>

<!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
<form class="panel management-form" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
    <?php foreach ($fields as $key => [$label, $type, $limit, $required]): ?>
        <label for="resident-<?= $escape($key) ?>"><?= $escape($label) ?></label>
        <input id="resident-<?= $escape($key) ?>" name="<?= $escape($key) ?>" type="<?= $escape($type) ?>"
            maxlength="<?= $limit ?>"<?= $required ? ' required' : '' ?> value="<?= $escape($values[$key]) ?>"
            <?= $key === 'cccd' ? 'inputmode="numeric" pattern="[0-9]{12}"' : '' ?>
            <?= isset($errors[$key]) ? 'aria-invalid="true" aria-describedby="resident-error-' . $escape($key) . '"' : '' ?>>
        <?php if (isset($errors[$key])): ?>
            <p id="resident-error-<?= $escape($key) ?>" class="field-error" role="alert"><?= $escape($errors[$key]) ?></p>
        <?php endif; ?>
    <?php endforeach; ?>

    <fieldset>
        <legend>Ảnh giấy tờ</legend>
        <p>JPEG, PNG hoặc WebP. Tối đa 2 MB mỗi ảnh.</p>
        <?php foreach (['front' => 'Mặt trước', 'back' => 'Mặt sau'] as $side => $label): ?>
            <?php $field = 'cccd_' . $side; ?>
            <label for="<?= $escape($field) ?>"><?= $escape($label) ?></label>
            <input id="<?= $escape($field) ?>" name="<?= $escape($field) ?>" type="file" accept="image/jpeg,image/png,image/webp">
            <?php if (isset($errors[$field])): ?><p class="field-error" role="alert"><?= $escape($errors[$field]) ?></p><?php endif; ?>
            <?php if (!empty($resident[$field . '_key'])): ?>
                <p><a href="<?= $escape(url('/manager/tenants/document.php?building_id=' . $buildingId . '&id=' . $id . '&side=' . $side)) ?>">
                    Xem ảnh <?= $escape(mb_strtolower($label, 'UTF-8')) ?>
                </a></p>
            <?php endif; ?>
        <?php endforeach; ?>
    </fieldset>
    <button class="workspace-button" type="submit">Lưu hồ sơ</button>
</form>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
