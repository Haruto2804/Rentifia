<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/TenantController.php';

$data = TenantController::index($_GET);
if ($data === null) {
    return;
}
$buildings = $data['buildings'];
$buildingId = $data['buildingId'];
$building = $data['building'];
$residents = $data['residents'];
$activeTenantIds = $data['activeTenantIds'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

/* Liệt kê hồ sơ theo tòa và cung cấp điều hướng sửa, thêm hoặc lưu trữ theo quyền. */

?>

<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($building === null): ?>
    <p class="panel">Bạn chưa có tòa nhà trong phạm vi quản lý.</p>
<?php else: ?>
    <div class="workspace-actions">
        <form class="filter-form" method="get" action="<?= $escape(url('/manager/tenants/index.php')) ?>">
            <label>Tòa nhà
                <select name="building_id">
                    <?php foreach ($buildings as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $buildingId === (int) $item['id'] ? ' selected' : '' ?>>
                            <?= $escape($item['name'] ?? 'Tòa nhà') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="secondary-button">Chọn tòa nhà</button>
        </form>
        <a class="workspace-button" href="<?= $escape(url('/manager/tenants/edit.php?building_id=' . $buildingId)) ?>">Thêm hồ sơ</a>
        <a class="secondary-button" href="<?= $escape(url('/manager/residence/index.php?building_id=' . $buildingId)) ?>">Danh sách cư trú (R2)</a>
    </div>

    <?php if (!$residents): ?>
        <p class="panel">Chưa có hồ sơ cư dân trong phạm vi tòa nhà này.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead><tr><th scope="col">Họ và tên</th><th scope="col">CCCD</th><th scope="col">Số điện thoại</th><th scope="col">Tài khoản</th><th scope="col">Thao tác</th></tr></thead>
                <tbody>
                    <?php foreach ($residents as $resident): ?>
                        <tr>
                            <td><?= $escape($resident['full_name'] ?? 'Chưa có tên') ?></td>
                            <td><?= $resident['cccd'] ? $escape('••••••••' . substr($resident['cccd'], -4)) : 'Chưa nhập' ?></td>
                            <td><?= $escape($resident['phone'] ?? 'Chưa nhập') ?></td>
                            <td><?= $resident['user_id'] === null ? 'Chưa liên kết' : 'Đã liên kết' ?></td>
                            <td class="workspace-actions">
                                <a href="<?= $escape(url('/manager/tenants/edit.php?building_id=' . $buildingId . '&id=' . $resident['id'])) ?>">Sửa hồ sơ</a>
                                <?php if (empty($activeTenantIds[(int) $resident['id']])): ?>
                                    <form method="post" action="<?= $escape(url('/manager/tenants/archive.php')) ?>" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                                        <input type="hidden" name="building_id" value="<?= $buildingId ?>">
                                        <input type="hidden" name="tenant_id" value="<?= (int) $resident['id'] ?>">
                                        <button class="secondary-button" type="submit">Lưu trữ</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge-pill">Đang cư trú</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
