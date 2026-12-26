<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/ServiceController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = ServiceController::saveService($_GET, $_POST);
} else {
    $data = ServiceController::index($_GET);
}
if ($data === null) {
    return;
}
$buildings = $data['buildings'];
$buildingId = $data['buildingId'];
$building = $data['building'];
$errors = $data['errors'];
$services = $data['services'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Hiển thị bảng giá dịch vụ của tòa và biểu mẫu nhập loại tính, đơn giá và đơn vị.

$servicesUrl = url('/manager/services/index.php');
?>
<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($errors): ?>
    <ul class="feedback feedback-error" role="alert">
        <?php foreach ($errors as $err): ?><li><?= $escape($err) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if ($building === null): ?>
    <p class="panel">Bạn chưa có tòa nhà trong phạm vi quản lý.</p>
<?php else: ?>
    <section class="panel room-filters">
        <form class="filter-form" method="get" action="<?= $escape($servicesUrl) ?>">
            <label>Tòa nhà
                <select name="building_id">
                    <?php foreach ($buildings as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $buildingId === (int) $item['id'] ? ' selected' : '' ?>>
                            <?= $escape($item['name'] ?? 'Tòa nhà') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="secondary-button" type="submit">Chọn tòa nhà</button>
        </form>
        <a href="<?= $escape(url('/manager/contracts/index.php?building_id=' . $buildingId)) ?>">Về hợp đồng</a>
    </section>

    <section class="panel" style="margin-top: 1rem;">
        <h2>Danh mục dịch vụ & đơn giá hiện hành</h2>
        <?php if (!$services): ?>
            <p>Chưa có dịch vụ nào cho tòa nhà này.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead>
                        <tr><th>Tên dịch vụ</th><th>Cách tính</th><th>Đơn giá</th><th>Đơn vị</th><th>Trạng thái</th><th>Cập nhật nhanh</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($services as $svc): ?>
                            <tr>
                                <td><?= $escape($svc['name']) ?></td>
                                <td><?= $escape(ServiceController::CALC_TYPES[strtoupper($svc['calc_type'])] ?? $svc['calc_type']) ?></td>
                                <td><?= number_format((float) $svc['current_price'], 0, ',', '.') ?> ₫</td>
                                <td><?= $escape($svc['unit']) ?></td>
                                <td><?= !empty($svc['is_active']) ? 'Đang áp dụng' : 'Tạm ngưng' ?></td>
                                <td>
                                    <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
                                    <form class="filter-form" method="post">
                                        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                                        <input type="hidden" name="service_id" value="<?= (int) $svc['id'] ?>">
                                        <input type="hidden" name="name" value="<?= $escape($svc['name']) ?>">
                                        <input type="hidden" name="calc_type" value="<?= $escape($svc['calc_type']) ?>">
                                        <input type="hidden" name="unit" value="<?= $escape($svc['unit']) ?>">
                                        <input name="current_price" style="width:8rem;" value="<?= $escape((string) $svc['current_price']) ?>">
                                        <label><input type="checkbox" name="is_active" value="1"<?= !empty($svc['is_active']) ? ' checked' : '' ?>> Bật</label>
                                        <button class="secondary-button" type="submit">Cập nhật</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel" style="margin-top: 1rem;">
        <h2>Thêm dịch vụ mới cho tòa nhà</h2>
        <form class="management-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <label>Tên dịch vụ <input name="name" required maxlength="100" placeholder="VD: Điện sinh hoạt, Nước máy, Giữ xe, Internet"></label>
            <label>Cách tính
                <select name="calc_type">
                    <?php foreach (ServiceController::CALC_TYPES as $k => $label): ?>
                        <option value="<?= $escape($k) ?>"><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Đơn giá (đồng) <input name="current_price" required inputmode="decimal"></label>
            <label>Đơn vị tính <input name="unit" required maxlength="20" placeholder="kWh / m3 / Phòng/Tháng / Xe/Tháng"></label>
            <label class="checkbox-label"><input type="checkbox" name="is_active" value="1" checked> Áp dụng ngay</label>
            <button class="workspace-button" type="submit">Thêm dịch vụ</button>
        </form>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
