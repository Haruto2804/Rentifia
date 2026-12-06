<?php if (!$buildings): ?>
    <p class="panel"><?= $buildingId === null
        ? 'Chưa có tòa nhà trong phạm vi quản lý.'
        : 'Không tìm thấy tòa nhà trong phạm vi của bạn.' ?></p>
<?php else: ?>
    <ul class="building-list">
        <?php foreach ($buildings as $building): ?>
            <li class="panel">
                <h2><?= $escape($building['name'] ?? 'Tòa nhà') ?></h2>
                <p><?= $escape($building['address'] ?? 'Chưa có địa chỉ') ?></p>
                <?php if ($buildingId === null): ?>
                    <a href="<?= $escape($buildingsUrl . '?id=' . $building['id']) ?>">Xem tòa nhà</a>
                <?php endif; ?>
                <p><a href="<?= $escape(\App\Core\Config::url('/manager/rooms?building_id=' . $building['id'])) ?>">Xem sơ đồ phòng</a></p>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($buildingId !== null): ?>
    <p><a href="<?= $escape($buildingsUrl) ?>">Về danh sách tòa nhà</a></p>
<?php endif; ?>
