<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/BuildingController.php';

$id = $_GET['id'] ?? null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = BuildingController::saveBuilding($id, $_POST);
} else {
    $data = BuildingController::edit($id);
}
if ($data === null) {
    return;
}
$floors = $data['floors'];
$managers = $data['managers'];
$managerBankAccount = $data['managerBankAccount'];
$values = $data['values'];
$floorNames = $data['floorNames'];
$newFloors = $data['newFloors'];
$removed = $data['removed'];
$errors = $data['errors'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Biểu mẫu lấy dữ liệu từ BuildingController. Tên input được giữ giống tên trường dùng khi POST.

$listUrl = url('/admin/buildings/index.php');
?>
<p class="workspace-actions">
    <a href="<?= $escape($listUrl) ?>">Về danh sách tòa nhà</a>
    <?php if ($id !== null): ?>
        <a href="<?= $escape(url('/manager/rooms/index.php?building_id=' . $id)) ?>">Xem phòng</a>
        <?php if ($floors): ?>
            <a href="<?= $escape(url('/manager/rooms/edit.php?building_id=' . $id)) ?>">Thêm phòng</a>
        <?php endif; ?>
    <?php endif; ?>
</p>
<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($errors): ?>
    <ul class="feedback feedback-error" role="alert">
        <?php foreach ($errors as $error): ?><li><?= $escape($error) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>
<!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
<form class="panel management-form" method="post">
    <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
    <label for="building-name">Tên tòa nhà</label>
    <input id="building-name" name="name" required maxlength="50" value="<?= $escape($values['name']) ?>">
    <label for="building-address">Địa chỉ</label>
    <input id="building-address" name="address" required maxlength="255" value="<?= $escape($values['address']) ?>">
    <label for="building-manager">Manager phụ trách</label>
    <select id="building-manager" name="manager_id">
        <option value="">Chưa phân công</option>
        <?php foreach ($managers as $manager): ?>
            <option value="<?= (int) $manager['id'] ?>"<?= $values['manager_id'] === (string) $manager['id'] ? ' selected' : '' ?>>
                <?= $escape($manager['username']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <fieldset id="tai-khoan-chu-tro">
        <legend>Tài khoản nhận tiền của chủ trọ</legend>
        <p>Hóa đơn mới của tòa dùng tài khoản này để khách chuyển khoản. Đây cũng là tài khoản nhận các khoản quản lý nộp.</p>
        <label for="building-bank-id">Mã ngân hàng (BIN / VietQR)</label>
        <input id="building-bank-id" name="bank_id" list="vietqr-banks" maxlength="6" value="<?= $escape($values['bank_id']) ?>" placeholder="Chọn hoặc nhập mã BIN (vd: 970415)">
        <?php require __DIR__ . '/../../layouts/vietqr_banks.php'; ?>
        <label for="building-bank-no">Số tài khoản</label>
        <input id="building-bank-no" name="bank_account_no" maxlength="19" value="<?= $escape($values['bank_account_no']) ?>">
        <label for="building-bank-name">Tên chủ tài khoản</label>
        <input id="building-bank-name" name="bank_account_name" maxlength="100" value="<?= $escape($values['bank_account_name']) ?>">
    </fieldset>
    <?php if ($managerBankAccount !== null): ?>
        <p>Tài khoản quản lý dùng cho hóa đơn cũ · <strong><?= $escape($managerBankAccount['bank_account_no']) ?></strong> · <?= $escape($managerBankAccount['bank_account_name']) ?> · BIN <?= $escape($managerBankAccount['bank_id']) ?>.</p>
    <?php endif; ?>
    <?php if ($id === null): ?>
        <label class="checkbox-label">
            <input type="checkbox" name="seed_default_services" value="1" checked>
            Tạo sẵn 4 dịch vụ mẫu (Điện 3.500đ/kWh, Nước 18.000đ/m³, Internet &amp; Rác 150.000đ, Giữ xe 120.000đ)
        </label>
    <?php endif; ?>

    <fieldset>
        <legend>Tầng</legend>
        <?php foreach ($floorNames as $floorId => $name): ?>
            <div class="floor-row">
                <label>Tên tầng
                    <input name="floors[<?= (int) $floorId ?>]" maxlength="50" value="<?= $escape($name ?? '') ?>">
                </label>
                <label class="checkbox-label">
                    <input type="checkbox" name="remove_floors[]" value="<?= (int) $floorId ?>"<?= in_array((int) $floorId, $removed, true) ? ' checked' : '' ?>>
                    Xóa tầng này khi lưu
                </label>
            </div>
        <?php endforeach; ?>
        <div id="new-floor-fields">
            <?php foreach ($newFloors ?: [''] as $name): ?>
                <label>Tên tầng mới
                    <input name="new_floors[]" maxlength="50" value="<?= $escape($name) ?>">
                </label>
            <?php endforeach; ?>
        </div>
        <button class="secondary-button" type="button" id="add-floor">Thêm ô nhập tầng</button>
    </fieldset>
    <button class="workspace-button" type="submit">Lưu tòa nhà và tầng</button>
</form>
<template id="new-floor-template">
    <label>Tên tầng mới
        <input name="new_floors[]" maxlength="50">
    </label>
</template>
<script src="<?= $escape(url('/assets/js/building-form.js')) ?>" defer></script>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
