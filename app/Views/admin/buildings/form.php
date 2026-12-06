<?php

use App\Core\Config;
use App\Core\Form;

$listUrl = Config::url('/admin/buildings');
?>
<p class="workspace-actions">
    <a href="<?= $escape($listUrl) ?>">Về danh sách tòa nhà</a>
    <?php if ($id !== null): ?>
        <a href="<?= $escape(Config::url('/manager/rooms?building_id=' . $id)) ?>">Xem phòng</a>
        <?php if ($floors): ?>
            <a href="<?= $escape(Config::url('/manager/rooms/edit?building_id=' . $id)) ?>">Thêm phòng</a>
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

    <fieldset>
        <legend>Tài khoản thụ hưởng VietQR</legend>
        <label for="building-bank-id">Mã ngân hàng (BIN / VietQR)</label>
        <input id="building-bank-id" name="bank_id" list="vietqr-banks" maxlength="50" value="<?= $escape($values['bank_id']) ?>" placeholder="Chọn hoặc nhập mã BIN (vd: 970415)">
        <datalist id="vietqr-banks">
            <option value="970415">VietinBank (970415)</option>
            <option value="970436">Vietcombank (970436)</option>
            <option value="970418">BIDV (970418)</option>
            <option value="970407">Techcombank (970407)</option>
            <option value="970422">MBBank (970422)</option>
            <option value="970416">ACB (970416)</option>
            <option value="970423">TPBank (970423)</option>
            <option value="970432">VPBank (970432)</option>
            <option value="970405">Agribank (970405)</option>
            <option value="970403">Sacombank (970403)</option>
        </datalist>
        <label for="building-bank-no">Số tài khoản</label>
        <input id="building-bank-no" name="bank_account_no" maxlength="30" value="<?= $escape($values['bank_account_no']) ?>">
        <label for="building-bank-name">Tên chủ tài khoản</label>
        <input id="building-bank-name" name="bank_account_name" maxlength="100" value="<?= $escape($values['bank_account_name']) ?>">
    </fieldset>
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
<script src="<?= $escape(Config::url('/assets/js/building-form.js')) ?>" defer></script>
