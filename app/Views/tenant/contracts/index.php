<?php

use App\Controllers\Tenant\PortalController;
use App\Controllers\Domain\ContractController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/Tenant/PortalController.php';
$data = PortalController::contracts();
if ($data === null) {
    return;
}
extract($data, EXTR_SKIP);

require __DIR__ . '/../../layouts/header.php';

// Hiển thị hợp đồng của khách thuê đã được lọc theo tài khoản ở controller.

$formatMoney = static fn (?string $amount): string => number_format((float) ($amount ?? 0), 0, ',', '.') . ' ₫';
?>
<?php if (!$contracts): ?>
    <p class="panel">Bạn chưa có hợp đồng lưu trú nào.</p>
<?php else: ?>
    <div class="table-scroll">
        <table class="workspace-table">
            <thead><tr><th>Mã HĐ</th><th>Tòa nhà / Phòng</th><th>Người đại diện</th><th>Thời hạn</th><th>Giá thuê</th><th>Tiền cọc</th><th>Trạng thái</th></tr></thead>
            <tbody>
                <?php foreach ($contracts as $c):
                    $st = strtoupper($c['status'] ?? '');
                ?>
                    <tr>
                        <td><?= $escape($c['contract_code']) ?></td>
                        <td><?= $escape($c['building_name']) ?> · <?= $escape($c['room_code']) ?> (<?= $escape($c['floor_name']) ?>)</td>
                        <td><?= $escape($c['representative_name']) ?></td>
                        <td><?= $escape((string) $c['start_date']) ?> → <?= $escape((string) ($c['end_date'] ?? 'Không thời hạn')) ?></td>
                        <td><?= $escape($formatMoney($c['agreed_rent_price'])) ?></td>
                        <td><?= $escape($formatMoney($c['deposit_amount'])) ?></td>
                        <td><?= $escape(ContractController::STATUSES[$st] ?? $st) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
