<?php

require_once __DIR__ . '/../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../Controllers/ReportController.php';

$data = ReportController::index($_GET);
if ($data === null) {
    return;
}
$buildings = $data['buildings'];
$buildingId = $data['buildingId'];
$year = $data['year'];
$month = $data['month'];
$report = $data['report'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../layouts/header.php';

// Trình bày kết quả từ Report theo kỳ, tòa nhà, doanh thu, đã thu và dư nợ.

$reportsUrl = url('/manager/reports.php');
$formatMoney = static fn (?string $amount): string => number_format((float) ($amount ?? 0), 0, ',', '.') . ' ₫';
$totals = $report['totals'];
?>
<section class="panel room-filters">
    <form class="filter-form" method="get" action="<?= $escape($reportsUrl) ?>">
        <label>Tòa nhà
            <select name="building_id">
                <option value="">Tất cả tòa nhà trong phạm vi</option>
                <?php foreach ($buildings as $item): ?>
                    <option value="<?= (int) $item['id'] ?>"<?= $buildingId === (int) $item['id'] ? ' selected' : '' ?>>
                        <?= $escape($item['name'] ?? 'Tòa nhà') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Tháng <input type="number" name="month" min="1" max="12" value="<?= $escape((string) ($month ?? '')) ?>" style="width:5rem;" placeholder="Tất cả"></label>
        <label>Năm <input type="number" name="year" min="2000" max="2100" value="<?= $escape((string) ($year ?? '')) ?>" style="width:6rem;" placeholder="Tất cả"></label>
        <button class="secondary-button" type="submit">Xem báo cáo</button>
    </form>
</section>

<section class="panel" style="margin-top: 1rem;">
    <h2>Tổng hợp toàn phạm vi</h2>
    <dl>
        <dt>Tỷ lệ lấp đầy</dt><dd><?= (int) $totals['occupied_count'] ?> / <?= (int) $totals['room_count'] ?> phòng (<?= $totals['occupancy_rate'] ?>%)</dd>
        <dt>Doanh thu phát sinh</dt><dd><?= $escape($formatMoney($totals['total_billed'])) ?></dd>
        <dt>Thực thu (phiếu thu)</dt><dd><?= $escape($formatMoney($totals['total_collected'])) ?></dd>
        <dt>Dư nợ còn phải thu</dt><dd><strong><?= $escape($formatMoney($totals['outstanding_debt'])) ?></strong></dd>
    </dl>
</section>

<section class="panel" style="margin-top: 1rem;">
    <h2>Chi tiết theo tòa nhà</h2>
    <?php if (!$report['buildings']): ?>
        <p>Chưa có dữ liệu tòa nhà trong phạm vi quản lý.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead>
                    <tr><th>Tòa nhà</th><th>Đang thuê / Tổng phòng</th><th>Lấp đầy</th><th>Doanh thu phát sinh</th><th>Thực thu</th><th>Dư nợ</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($report['buildings'] as $row): ?>
                        <tr>
                            <td><?= $escape($row['name']) ?></td>
                            <td><?= (int) $row['occupied_count'] ?> / <?= (int) $row['room_count'] ?></td>
                            <td><?= $row['occupancy_rate'] ?>%</td>
                            <td><?= $escape($formatMoney($row['total_billed'])) ?></td>
                            <td><?= $escape($formatMoney($row['total_collected'])) ?></td>
                            <td><?= $escape($formatMoney($row['outstanding_debt'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
