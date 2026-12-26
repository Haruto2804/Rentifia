<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/ResidenceController.php';

$data = ResidenceController::index($_GET);
if ($data === null) {
    return;
}
$buildings = $data['buildings'];
$buildingId = $data['buildingId'];
$building = $data['building'];
$floors = $data['floors'];
$floorId = $data['floorId'];
$checkDate = $data['checkDate'];
$residents = $data['residents'];
$vehicles = $data['vehicles'];
$activeContracts = $data['activeContracts'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Hiển thị cư trú R2 và phương tiện theo bộ lọc. Tệp xuất dùng cùng tham số đang chọn.

$resUrl = url('/manager/residence/index.php');
?>
<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($building === null): ?>
    <p class="panel">Bạn chưa có tòa nhà trong phạm vi quản lý.</p>
<?php else: ?>
    <section class="panel room-filters">
        <form class="filter-form" method="get" action="<?= $escape($resUrl) ?>">
            <label>Tòa nhà
                <select name="building_id">
                    <?php foreach ($buildings as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $buildingId === (int) $item['id'] ? ' selected' : '' ?>>
                            <?= $escape($item['name'] ?? 'Tòa nhà') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Tầng
                <select name="floor_id">
                    <option value="">Tất cả tầng</option>
                    <?php foreach ($floors as $f): ?>
                        <option value="<?= (int) $f['id'] ?>"<?= $floorId === (int) $f['id'] ? ' selected' : '' ?>><?= $escape($f['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Ngày kiểm tra
                <input type="date" name="check_date" value="<?= $escape($checkDate) ?>">
            </label>
            <button class="secondary-button" type="submit">Xem danh sách R2</button>
        </form>
        <div class="workspace-actions">
            <a class="workspace-button" href="<?= $escape(url('/manager/residence/export.php?building_id=' . $buildingId . ($floorId ? '&floor_id=' . $floorId : '') . '&check_date=' . $checkDate)) ?>">Xuất CSV cư trú (R2)</a>
        </div>
    </section>

    <section class="panel" style="margin-top: 1rem;">
        <h2>Danh sách cư trú hiệu lực ngày <?= $escape($checkDate) ?> (<?= count($residents) ?> người)</h2>
        <?php if (!$residents): ?>
            <p>Không có cư dân đang cư trú phù hợp bộ lọc.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead>
                        <tr><th>Tầng</th><th>Phòng</th><th>Họ tên</th><th>Vai trò</th><th>CCCD</th><th>SĐT</th><th>Quê quán</th><th>Phương tiện</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($residents as $r): ?>
                            <tr>
                                <td><?= $escape($r['floor_name']) ?></td>
                                <td><?= $escape($r['room_code']) ?></td>
                                <td><?= $escape($r['full_name']) ?></td>
                                <td><?= !empty($r['is_representative']) ? 'Đại diện' : 'Ở ghép' ?></td>
                                <td><?= $escape($r['cccd']) ?></td>
                                <td><?= $escape($r['phone'] ?? '—') ?></td>
                                <td><?= $escape($r['hometown'] ?? '—') ?></td>
                                <td><?= $escape($r['vehicle_summary'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel" style="margin-top: 1rem;">
        <h2>Phương tiện đang đăng ký (<?= count($vehicles) ?>)</h2>
        <?php if ($vehicles): ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead><tr><th>Phòng</th><th>Cư dân</th><th>Loại xe</th><th>Biển số</th><th>Mô tả</th><th>Thao tác</th></tr></thead>
                    <tbody>
                        <?php foreach ($vehicles as $v): ?>
                            <tr>
                                <td><?= $escape($v['room_code']) ?></td>
                                <td><?= $escape($v['full_name']) ?></td>
                                <td><?= $escape(ResidenceController::VEHICLE_TYPES[$v['vehicle_type']] ?? $v['vehicle_type']) ?></td>
                                <td><?= $escape($v['license_plate']) ?></td>
                                <td><?= $escape($v['brand_color'] ?? '—') ?></td>
                                <td>
                                    <form method="post" action="<?= $escape(url('/manager/vehicles.php')) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                                        <input type="hidden" name="building_id" value="<?= $buildingId ?>">
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="vehicle_id" value="<?= (int) $v['id'] ?>">
                                        <button class="secondary-button" type="submit">Hủy xe</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($activeContracts): ?>
            <form class="management-form" method="post" action="<?= $escape(url('/manager/vehicles.php')) ?>" style="margin-top: .75rem;">
                <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                <input type="hidden" name="building_id" value="<?= $buildingId ?>">
                <label>Hợp đồng
                    <select name="contract_id">
                        <?php foreach ($activeContracts as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= $escape($c['room_code']) ?> · <?= $escape($c['contract_code']) ?> (<?= $escape($c['representative_name']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Cư dân (ID)
                    <select name="tenant_id">
                        <?php foreach ($residents as $r): ?>
                            <option value="<?= (int) $r['tenant_id'] ?>"><?= $escape($r['room_code']) ?> · <?= $escape($r['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Loại phương tiện
                    <select name="vehicle_type">
                        <?php foreach (ResidenceController::VEHICLE_TYPES as $k => $label): ?>
                            <option value="<?= $escape($k) ?>"><?= $escape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Biển số xe <input name="license_plate" required maxlength="20"></label>
                <label>Hãng / Màu sắc <input name="brand_color" maxlength="100"></label>
                <button class="workspace-button" type="submit">Đăng ký phương tiện</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
