<?php use App\Core\Config; ?>

<p class="workspace-actions">
    <a class="workspace-button" href="<?= $escape(Config::url('/admin/buildings/edit')) ?>">Thêm tòa nhà</a>
    <a href="<?= $escape(Config::url('/manager/rooms')) ?>">Sơ đồ phòng</a>
</p>
<?php if (!$buildings): ?>
    <p class="panel">Chưa có tòa nhà. Thêm tòa nhà và tầng để bắt đầu quản lý phòng.</p>
<?php else: ?>
    <ul class="building-list">
        <?php foreach ($buildings as $item): ?>
            <li class="panel">
                <h2><?= $escape($item['name'] ?? 'Tòa nhà') ?></h2>
                <p><?= $escape($item['address'] ?? 'Chưa có địa chỉ') ?></p>
                <p>Manager: <?= $escape($item['manager_name'] ?? 'Chưa phân công') ?></p>
                <a href="<?= $escape(Config::url('/admin/buildings/edit?id=' . $item['id'])) ?>">Sửa tòa nhà và tầng</a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
