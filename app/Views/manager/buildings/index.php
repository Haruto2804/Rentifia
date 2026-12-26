<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/BuildingController.php';

$data = BuildingController::assigned($_GET);
if ($data === null) {
    return;
}
$buildingId = $data['buildingId'];
$buildings = $data['buildings'];
$floors = $data['floors'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];
$buildingsUrl = $data['buildingsUrl'];

require __DIR__ . '/../../layouts/header.php';

/* Liệt kê tòa được phân công và các đường đi tới phòng, hợp đồng, cư dân, điện nước và hóa đơn. */
?>

<?php if (!$buildings): ?>
    <p class="panel"><?= $buildingId === null
        ? 'Bạn chưa được phân công tòa nhà.'
        : 'Không tìm thấy tòa nhà trong phạm vi của bạn.' ?></p>
<?php else: ?>
    <ul class="building-list">
        <?php foreach ($buildings as $building): ?>
            <li class="panel">
                <h2><?= $escape($building['name'] ?? 'Tòa nhà') ?></h2>
                <p><?= $escape($building['address'] ?? 'Chưa có địa chỉ') ?></p>
                <p><?= (int) $building['floor_count'] ?> tầng · <?= (int) $building['room_count'] ?> phòng · <?= (int) $building['available_count'] ?> phòng trống</p>
                <div class="workspace-actions">
                    <?php if ($buildingId === null): ?>
                        <a href="<?= $escape($buildingsUrl . '?id=' . $building['id']) ?>">Xem các tầng</a>
                    <?php endif; ?>
                    <a href="<?= $escape(url('/manager/rooms/index.php?building_id=' . $building['id'])) ?>">Xem phòng</a>
                    <?php if ((int) $building['floor_count'] > 0): ?>
                        <a href="<?= $escape(url('/manager/rooms/edit.php?building_id=' . $building['id'])) ?>">Thêm phòng</a>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($buildingId !== null): ?>
    <?php if ($floors): ?>
        <section class="panel">
            <h2>Các tầng của tòa nhà</h2>
            <ul>
                <?php foreach ($floors as $floor): ?>
                    <li>
                        <a href="<?= $escape(url('/manager/rooms/index.php?building_id=' . $buildingId . '&floor_id=' . $floor['id'])) ?>">
                            <?= $escape($floor['name'] ?? 'Tầng') ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
    <p><a href="<?= $escape($buildingsUrl) ?>">Về danh sách tòa nhà</a></p>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
