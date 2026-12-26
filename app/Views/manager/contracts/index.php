<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/ContractController.php';

$data = ContractController::index($_GET);
if ($data === null) {
    return;
}
$buildings = $data['buildings'];
$buildingId = $data['buildingId'];
$building = $data['building'];
$status = $data['status'];
$contracts = $data['contracts'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Dựng danh sách hợp đồng trong tòa đang chọn và hiển thị trạng thái theo bộ lọc.

$contractsUrl = url('/manager/contracts/index.php');
$formatMoney = static fn (?string $amount): string => number_format((float) ($amount ?? 0), 0, ',', '.') . ' ₫';
?>
<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($building === null): ?>
    <p class="panel">Bạn chưa có tòa nhà trong phạm vi quản lý.</p>
<?php else: ?>
    <section class="panel room-filters">
        <form class="filter-form" method="get" action="<?= $escape($contractsUrl) ?>">
            <label>Tòa nhà
                <select name="building_id">
                    <?php foreach ($buildings as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $buildingId === (int) $item['id'] ? ' selected' : '' ?>>
                            <?= $escape($item['name'] ?? 'Tòa nhà') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Trạng thái
                <select name="status">
                    <option value="">Tất cả trạng thái</option>
                    <?php foreach (ContractController::STATUSES as $key => $label): ?>
                        <option value="<?= $escape($key) ?>"<?= $status === $key ? ' selected' : '' ?>><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="secondary-button" type="submit">Lọc hợp đồng</button>
        </form>
        <div class="workspace-actions">
            <a class="workspace-button" href="<?= $escape(url('/manager/contracts/create.php?building_id=' . $buildingId)) ?>">Lập hợp đồng mới</a>
            <a class="secondary-button" href="<?= $escape(url('/manager/rooms/index.php?building_id=' . $buildingId)) ?>">Sơ đồ phòng</a>
        </div>
    </section>

    <?php if (!$contracts): ?>
        <p class="panel">Chưa có hợp đồng phù hợp bộ lọc trong tòa nhà này.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead>
                    <tr>
                        <th>Mã hợp đồng</th>
                        <th>Phòng</th>
                        <th>Người đại diện</th>
                        <th>Thời hạn</th>
                        <th>Giá thuê chốt</th>
                        <th>Tiền cọc</th>
                        <th>Trạng thái</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($contracts as $item):
                        $st = strtoupper($item['status'] ?? '');
                    ?>
                        <tr>
                            <td><?= $escape($item['contract_code'] ?? '#' . $item['id']) ?></td>
                            <td><?= $escape($item['room_code']) ?> (<?= $escape($item['floor_name']) ?>)</td>
                            <td><?= $escape($item['representative_name']) ?></td>
                            <td><?= $escape((string) $item['start_date']) ?> → <?= $escape((string) ($item['end_date'] ?? 'Không thời hạn')) ?></td>
                            <td><?= $escape($formatMoney($item['agreed_rent_price'])) ?></td>
                            <td><?= $escape($formatMoney($item['deposit_amount'])) ?></td>
                            <td><?= $escape(ContractController::STATUSES[$st] ?? $st) ?></td>
                            <td>
                                <a href="<?= $escape(url('/manager/contracts/show.php?building_id=' . $buildingId . '&id=' . $item['id'])) ?>">Chi tiết / Xử lý</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
