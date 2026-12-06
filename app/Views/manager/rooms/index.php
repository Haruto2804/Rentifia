<?php

use App\Core\Config;
use App\Model\Room;

$roomsUrl = Config::url('/manager/rooms');
$formatPrice = static function (string $price): string {
    [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole)
        . ($fraction !== '' && $fraction !== '00' ? ',' . $fraction : '') . ' ₫';
};
?>
<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($building === null): ?>
    <p class="panel">Bạn chưa có tòa nhà trong phạm vi quản lý.</p>
<?php else: ?>
    <section class="panel room-filters" aria-label="Bộ lọc phòng">
        <form class="filter-form" method="get" action="<?= $escape($roomsUrl) ?>">
            <label>Tòa nhà
                <select name="building_id" data-room-building="<?= $buildingId ?>">
                    <?php foreach ($buildings as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $buildingId === (int) $item['id'] ? ' selected' : '' ?>>
                            <?= $escape($item['name'] ?? 'Tòa nhà') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="secondary-button" type="submit">Chọn tòa nhà</button>
        </form>
        <form class="filter-form" method="get" action="<?= $escape($roomsUrl) ?>">
            <input type="hidden" name="building_id" value="<?= $buildingId ?>">
            <label>Tầng
                <select name="floor_id">
                    <option value="">Tất cả tầng</option>
                    <?php foreach ($floors as $floor): ?>
                        <option value="<?= (int) $floor['id'] ?>"<?= $floorId === (int) $floor['id'] ? ' selected' : '' ?>>
                            <?= $escape($floor['name'] ?? 'Tầng') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Trạng thái
                <select name="status">
                    <option value="">Tất cả trạng thái</option>
                    <?php foreach (Room::STATUSES as $key => $label): ?>
                        <option value="<?= $escape($key) ?>"<?= $status === $key ? ' selected' : '' ?>><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="secondary-button" type="submit">Lọc phòng</button>
        </form>
    </section>

    <div class="workspace-actions room-toolbar">
        <p><?= count($rooms) ?> phòng hiển thị<?php foreach (Room::STATUSES as $key => $label): ?>
            · <?= $escape($label) ?> <?= $counts[$key] ?><?php endforeach; ?>
        </p>
        <?php if ($floors): ?>
            <a class="workspace-button" href="<?= $escape(Config::url('/manager/rooms/edit?building_id=' . $buildingId . ($floorId === null ? '' : '&floor_id=' . $floorId))) ?>">Thêm phòng</a>
        <?php endif; ?>
    </div>
    <?php if (!$floors): ?>
        <p class="panel">Tòa nhà chưa có tầng. Admin có thể thêm tầng trong mục Tòa nhà và tầng.</p>
    <?php elseif (!$groups): ?>
        <p class="panel">Chưa có phòng phù hợp bộ lọc.</p>
    <?php endif; ?>
    <?php foreach ($groups as $floorRooms): ?>
        <section class="room-floor">
            <h2><?= $escape($floorRooms[0]['floor_name'] ?? 'Tầng') ?></h2>
            <ul class="building-list">
                <?php foreach ($floorRooms as $room):
                    $roomStatus = strtoupper($room['status'] ?? '');
                    $statusClass = isset(Room::STATUSES[$roomStatus]) ? strtolower($roomStatus) : 'unknown';
                ?>
                    <li class="panel room-card">
                        <h3><?= $escape($room['room_code'] ?? 'Chưa có mã phòng') ?></h3>
                        <p class="room-status <?= $escape($statusClass) ?>"><?= $escape(Room::STATUSES[$roomStatus] ?? 'Chưa xác định') ?></p>
                        <p><?= $room['base_price'] === null ? 'Chưa niêm yết giá' : $escape($formatPrice($room['base_price'])) ?></p>
                        <p>Sức chứa <?= $escape((string) ($room['max_occupants'] ?? 'chưa cập nhật')) ?></p>
                        <div class="workspace-actions">
                            <a href="<?= $escape(Config::url('/manager/rooms/edit?building_id=' . $buildingId . '&id=' . $room['id'])) ?>">Sửa phòng</a>
                            <?php if ($canDeleteRooms): ?>
                                <a class="danger-link" href="<?= $escape(Config::url('/admin/rooms/delete?building_id=' . $buildingId . '&id=' . $room['id'])) ?>">Xóa phòng</a>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
    <script src="<?= $escape(Config::url('/assets/js/room-filters.js')) ?>" defer></script>
<?php endif; ?>
