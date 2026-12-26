<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/UtilityReadingController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = UtilityReadingController::adjustReading($_GET, $_POST, $_FILES);
} else {
    $data = UtilityReadingController::adjustForm($_GET);
}
if ($data === null) {
    return;
}
$buildingId = $data['buildingId'];
$reading = $data['reading'];
$errors = $data['errors'];
$values = $data['values'];
$listUrl = $data['listUrl'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Hiển thị chỉ số đã chốt và gửi chỉ số, lý do hiệu chỉnh cùng ảnh nếu có.

?>
<p><a href="<?= $escape($listUrl) ?>">Về bảng chốt điện nước</a></p>
<?php if ($errors): ?>
    <ul class="feedback feedback-error" role="alert">
        <?php foreach ($errors as $err): ?><li><?= $escape($err) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<section class="panel">
    <p>Phòng <strong><?= $escape($reading['room_code']) ?></strong> · Hợp đồng <strong><?= $escape($reading['contract_code']) ?></strong> · Kỳ <?= (int) $reading['billing_month'] ?>/<?= (int) $reading['billing_year'] ?></p>
    <p>Chỉ số cũ: Điện <strong><?= (int) $reading['electric_old'] ?></strong> · Nước <strong><?= (int) $reading['water_old'] ?></strong></p>

    <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
    <form class="management-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
        <label>Chỉ số điện mới <input name="electric_new" type="number" min="<?= (int) $reading['electric_old'] ?>" required value="<?= $escape($values['electric_new']) ?>"></label>
        <label>Ảnh công tơ điện mới (tùy chọn) <input name="electric_image" type="file" accept="image/jpeg,image/png,image/webp"></label>
        <?php if (MeterImages::isLocalKey($reading['electric_image_url'] ?? null)): ?>
            <p><a href="<?= $escape(url('/manager/meters/image.php?id=' . $reading['id'] . '&type=electric')) ?>">Xem ảnh điện hiện tại</a></p>
        <?php endif; ?>

        <label>Chỉ số nước mới <input name="water_new" type="number" min="<?= (int) $reading['water_old'] ?>" required value="<?= $escape($values['water_new']) ?>"></label>
        <label>Ảnh công tơ nước mới (tùy chọn) <input name="water_image" type="file" accept="image/jpeg,image/png,image/webp"></label>
        <?php if (MeterImages::isLocalKey($reading['water_image_url'] ?? null)): ?>
            <p><a href="<?= $escape(url('/manager/meters/image.php?id=' . $reading['id'] . '&type=water')) ?>">Xem ảnh nước hiện tại</a></p>
        <?php endif; ?>

        <label>Lý do hiệu chỉnh (bắt buộc) <input name="adjustment_reason" required maxlength="255" value="<?= $escape($values['adjustment_reason']) ?>"></label>
        <button class="workspace-button" type="submit">Lưu hiệu chỉnh</button>
    </form>
</section>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
