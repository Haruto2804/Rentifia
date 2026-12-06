<?php use App\Core\Config; ?>

<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($building === null): ?>
    <p class="panel">Bạn chưa có tòa nhà trong phạm vi quản lý.</p>
<?php else: ?>
    <div class="workspace-actions">
        <form class="filter-form" method="get" action="<?= $escape(Config::url('/manager/tenants')) ?>">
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
        <a class="workspace-button" href="<?= $escape(Config::url('/manager/tenants/edit?building_id=' . $buildingId)) ?>">Thêm hồ sơ</a>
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
                            <td><a href="<?= $escape(Config::url('/manager/tenants/edit?building_id=' . $buildingId . '&id=' . $resident['id'])) ?>">Sửa hồ sơ</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>
