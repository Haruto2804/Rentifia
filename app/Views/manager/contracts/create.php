<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/ContractController.php';

// GET mang ID tòa và phòng gợi ý. POST mang người đại diện, thời hạn, giá và chỉ số bàn giao.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = ContractController::createContract($_GET, $_POST);
} else {
    $data = ContractController::createForm($_GET);
}
if ($data === null) {
    return;
}
$buildingId = $data['buildingId'];
$building = $data['building'];
$rooms = $data['rooms'];
$tenants = $data['tenants'];
$buildingServices = $data['buildingServices'];
$lastMeterByRoom = $data['lastMeterByRoom'];
$values = $data['values'];
$errors = $data['errors'];
$listUrl = $data['listUrl'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Nhận lựa chọn phòng và hồ sơ cư dân từ controller rồi nhập thông tin hợp đồng và bàn giao.

?>
<p><a href="<?= $escape($listUrl) ?>">Về danh sách hợp đồng</a></p>
<p><?= $escape($building['name'] ?? 'Tòa nhà') ?></p>

<?php if (isset($errors['details'])): ?>
    <p class="feedback feedback-error" role="alert"><?= $escape($errors['details']) ?></p>
<?php endif; ?>

<?php if (!$rooms): ?>
    <p class="panel">Không còn phòng Trống hoặc Đã đặt cọc để lập hợp đồng mới.</p>
<?php elseif (!$tenants): ?>
    <p class="panel">Chưa có hồ sơ cư dân hợp lệ trong tòa nhà. <a href="<?= $escape(url('/manager/tenants/edit.php?building_id=' . $buildingId)) ?>">Thêm hồ sơ cư dân</a></p>
<?php else: ?>
    <?php // Chỉ dựng form khi controller tìm được cả phòng có thể thuê lẫn hồ sơ người đại diện. ?>
    <form class="panel management-form" method="post">
        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">

        <label for="contract-room">Phòng</label>
        <select id="contract-room" name="room_id" required>
            <?php foreach ($rooms as $room):
                $rid = (int) $room['id'];
                $lm = $lastMeterByRoom[$rid] ?? ['electric' => 0, 'water' => 0];
            ?>
                <option value="<?= $rid ?>"
                    data-price="<?= $escape((string) $room['base_price']) ?>"
                    data-electric="<?= (int) $lm['electric'] ?>"
                    data-water="<?= (int) $lm['water'] ?>"
                    <?= $values['room_id'] === (string) $rid ? ' selected' : '' ?>>
                    <?= $escape($room['room_code']) ?> · <?= $escape($room['floor_name']) ?> · <?= number_format((float) $room['base_price'], 0, ',', '.') ?> đ (Tối đa <?= (int) $room['max_occupants'] ?> người)
                </option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($errors['room_id'])): ?><p class="field-error"><?= $escape($errors['room_id']) ?></p><?php endif; ?>

        <label for="contract-rep">Người đại diện hợp đồng</label>
        <select id="contract-rep" name="representative_id" required>
            <?php foreach ($tenants as $t): ?>
                <option value="<?= (int) $t['id'] ?>"<?= $values['representative_id'] === (string) $t['id'] ? ' selected' : '' ?>>
                    <?= $escape($t['full_name']) ?> · CCCD <?= $escape($t['cccd']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($errors['representative_id'])): ?><p class="field-error"><?= $escape($errors['representative_id']) ?></p><?php endif; ?>

        <label for="contract-code">Mã hợp đồng (để trống để tự sinh)</label>
        <input id="contract-code" name="contract_code" maxlength="50" value="<?= $escape($values['contract_code']) ?>">
        <?php if (isset($errors['contract_code'])): ?><p class="field-error"><?= $escape($errors['contract_code']) ?></p><?php endif; ?>

        <label for="contract-start">Ngày bắt đầu</label>
        <input id="contract-start" name="start_date" type="date" required value="<?= $escape($values['start_date']) ?>">
        <?php if (isset($errors['start_date'])): ?><p class="field-error"><?= $escape($errors['start_date']) ?></p><?php endif; ?>

        <label for="contract-end">Ngày kết thúc</label>
        <input id="contract-end" name="end_date" type="date" value="<?= $escape($values['end_date']) ?>">
        <?php if (isset($errors['end_date'])): ?><p class="field-error"><?= $escape($errors['end_date']) ?></p><?php endif; ?>

        <label for="contract-price">Giá thuê thỏa thuận (đồng/tháng)</label>
        <input id="contract-price" name="agreed_rent_price" required inputmode="decimal" value="<?= $escape($values['agreed_rent_price']) ?>">
        <?php if (isset($errors['agreed_rent_price'])): ?><p class="field-error"><?= $escape($errors['agreed_rent_price']) ?></p><?php endif; ?>

        <label for="contract-deposit">Tiền đặt cọc (đồng)</label>
        <input id="contract-deposit" name="deposit_amount" required inputmode="decimal" value="<?= $escape($values['deposit_amount']) ?>">
        <?php if (isset($errors['deposit_amount'])): ?><p class="field-error"><?= $escape($errors['deposit_amount']) ?></p><?php endif; ?>

        <label for="contract-electric">Chỉ số điện bàn giao</label>
        <input id="contract-electric" name="initial_electric_index" type="number" min="0" required value="<?= $escape($values['initial_electric_index']) ?>">

        <label for="contract-water">Chỉ số nước bàn giao</label>
        <input id="contract-water" name="initial_water_index" type="number" min="0" required value="<?= $escape($values['initial_water_index']) ?>">

        <label for="contract-status">Trạng thái hợp đồng</label>
        <select id="contract-status" name="status">
            <option value="ACTIVE"<?= $values['status'] === 'ACTIVE' ? ' selected' : '' ?>>Kích hoạt ngay (Phòng -> Đang thuê)</option>
            <option value="DRAFT"<?= $values['status'] === 'DRAFT' ? ' selected' : '' ?>>Đặt cọc / Nháp (Phòng -> Đã đặt cọc)</option>
        </select>

        <fieldset>
            <legend>Biên nhận tiền cọc</legend>
            <label class="checkbox-label">
                <input type="checkbox" name="record_deposit" value="1"<?= $values['record_deposit'] === '1' ? ' checked' : '' ?>>
                Ghi nhận phiếu thu tiền cọc ngay khi lập hợp đồng
            </label>
            <label for="deposit-method">Hình thức thu cọc</label>
            <select id="deposit-method" name="deposit_method">
                <option value="CASH"<?= $values['deposit_method'] === 'CASH' ? ' selected' : '' ?>>Tiền mặt</option>
                <option value="BANK_TRANSFER"<?= $values['deposit_method'] === 'BANK_TRANSFER' ? ' selected' : '' ?>>Chuyển khoản</option>
            </select>
            <label for="deposit-note">Ghi chú biên nhận cọc</label>
            <input id="deposit-note" name="deposit_note" maxlength="255" value="<?= $escape($values['deposit_note']) ?>">
        </fieldset>

        <?php if (!empty($buildingServices)): ?>
            <fieldset>
                <legend>Đăng ký dịch vụ cố định kèm hợp đồng</legend>
                <?php foreach ($buildingServices as $bs):
                    $sid = (int) $bs['id'];
                ?>
                    <div class="floor-row">
                        <label class="checkbox-label">
                            <input type="checkbox" name="services[<?= $sid ?>][enabled]" value="1">
                            <?= $escape($bs['name']) ?> (<?= number_format((float) $bs['current_price'], 0, ',', '.') ?> đ / <?= $escape($bs['unit']) ?>)
                        </label>
                        <label>SL
                            <input type="number" name="services[<?= $sid ?>][quantity]" min="1" max="100" value="1" style="width:5rem;">
                        </label>
                    </div>
                <?php endforeach; ?>
            </fieldset>
        <?php endif; ?>

        <button class="workspace-button" type="submit">Lưu hợp đồng</button>
    </form>
    <script>
        const roomSelect = document.getElementById('contract-room');
        if (roomSelect) {
            roomSelect.addEventListener('change', () => {
                const opt = roomSelect.options[roomSelect.selectedIndex];
                if (!opt) return;
                document.getElementById('contract-price').value = opt.dataset.price || '';
                document.getElementById('contract-deposit').value = opt.dataset.price || '';
                document.getElementById('contract-electric').value = opt.dataset.electric || '0';
                document.getElementById('contract-water').value = opt.dataset.water || '0';
            });
        }
    </script>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
