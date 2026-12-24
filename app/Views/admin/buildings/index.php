<?php

use App\Controllers\Admin\BuildingController;
use App\Core\Config;
use App\Controllers\Domain\BuildingController as DomainBuildingController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/Admin/BuildingController.php';
$data = BuildingController::index();
if ($data === null) {
    return;
}
extract($data, EXTR_SKIP);

require __DIR__ . '/../../layouts/header.php';

// Dựng danh sách tòa nhà với số tầng, phòng và phân công đã đọc từ MySQL.

?>

<p class="workspace-actions">
    <a class="workspace-button" href="<?= $escape(Config::url('/admin/buildings/edit.php')) ?>">Thêm tòa nhà</a>
    <a href="<?= $escape(Config::url('/manager/rooms/index.php')) ?>">Sơ đồ phòng</a>
</p>
<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if (!$buildings): ?>
    <p class="panel">Chưa có tòa nhà. Thêm tòa nhà và tầng để bắt đầu quản lý phòng.</p>
<?php else: ?>
    <ul class="building-list">
        <?php foreach ($buildings as $item): ?>
            <li class="panel">
                <h2><?= $escape($item['name'] ?? 'Tòa nhà') ?></h2>
                <p><?= $escape($item['address'] ?? 'Chưa có địa chỉ') ?></p>
                <p>Manager: <?= $escape($item['manager_name'] ?? 'Chưa phân công') ?></p>
                <?php if (DomainBuildingController::hasOwnerBankAccount($item)): ?>
                    <p>Tài khoản chủ trọ · <?= $escape($item['bank_id']) ?> · đuôi <?= $escape(substr($item['bank_account_no'], -4)) ?></p>
                <?php else: ?>
                    <p>Tài khoản chủ trọ cần bổ sung.</p>
                <?php endif; ?>
                <p><?= (int) $item['floor_count'] ?> tầng · <?= (int) $item['room_count'] ?> phòng</p>
                <div class="workspace-actions">
                    <a href="<?= $escape(Config::url('/admin/buildings/edit.php?id=' . $item['id'])) ?>">Sửa tòa nhà và tầng</a>
                    <a href="<?= $escape(Config::url('/admin/buildings/edit.php?id=' . $item['id'] . '#tai-khoan-chu-tro')) ?>">Tài khoản chủ trọ</a>
                    <a href="<?= $escape(Config::url('/manager/rooms/index.php?building_id=' . $item['id'])) ?>">Xem phòng</a>
                    <?php if ((int) $item['floor_count'] > 0): ?>
                        <a href="<?= $escape(Config::url('/manager/rooms/edit.php?building_id=' . $item['id'])) ?>">Thêm phòng</a>
                    <?php endif; ?>
                    <a class="danger-link" href="<?= $escape(Config::url('/admin/buildings/delete.php?id=' . $item['id'])) ?>">Xóa tòa nhà</a>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
