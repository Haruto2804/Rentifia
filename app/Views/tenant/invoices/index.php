<?php

use App\Controllers\Tenant\PortalController;
use App\Core\Config;
use App\Controllers\Domain\InvoiceController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/Tenant/PortalController.php';
$data = PortalController::invoices();
if ($data === null) {
    return;
}
extract($data, EXTR_SKIP);

require __DIR__ . '/../../layouts/header.php';

// Liệt kê hóa đơn của tài khoản đang đăng nhập và dẫn vào từng trang chi tiết.

$formatMoney = static fn (?string $amount): string => number_format((float) ($amount ?? 0), 0, ',', '.') . ' ₫';
?>
<?php if (!$invoices): ?>
    <p class="panel">Bạn chưa có hóa đơn nào.</p>
<?php else: ?>
    <div class="table-scroll">
        <table class="workspace-table">
            <thead><tr><th>Mã hóa đơn</th><th>Phòng</th><th>Kỳ</th><th>Tổng tiền</th><th>Đã đóng</th><th>Còn lại</th><th>Trạng thái</th><th>Chi tiết</th></tr></thead>
            <tbody>
                <?php foreach ($invoices as $inv):
                    $rem = max(0, (float) $inv['total_amount'] - (float) ($inv['paid_amount'] ?? 0));
                    $st = strtoupper($inv['status'] ?? '');
                ?>
                    <tr>
                        <td><?= $escape($inv['invoice_code']) ?></td>
                        <td><?= $escape($inv['building_name']) ?> · <?= $escape($inv['room_code']) ?></td>
                        <td><?= (int) $inv['billing_month'] ?>/<?= (int) $inv['billing_year'] ?></td>
                        <td><?= $escape($formatMoney($inv['total_amount'])) ?></td>
                        <td><?= $escape($formatMoney($inv['paid_amount'])) ?></td>
                        <td><?= $escape($formatMoney((string) $rem)) ?></td>
                        <td><?= $escape(InvoiceController::STATUSES[$st] ?? $st) ?></td>
                        <td><a href="<?= $escape(Config::url('/tenant/invoices/show.php?id=' . $inv['id'])) ?>">Xem chi tiết</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
