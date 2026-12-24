<?php

use App\Controllers\DashboardController;
use App\Core\Config;
use App\Controllers\Domain\InvoiceController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/DashboardController.php';
$data = DashboardController::tenant();
if ($data === null) {
    return;
}
extract($data, EXTR_SKIP);

require __DIR__ . '/../../layouts/header.php';

// Tóm tắt dữ liệu cư trú, các hóa đơn phải trả và đường dẫn cá nhân của Tenant.

$payable = $openInvoices[0] ?? null;
$totalDue = number_format(array_sum(array_column($openInvoices, 'remaining_amount')), 2, '.', '');
?>
<div class="dashboard-stack">
    <?php if ($profile === null): ?>
        <section class="panel">
            <h2>Liên kết hồ sơ khách thuê</h2>
            <p>Nhờ quản lý kiểm tra hồ sơ thuê và chủ trọ liên kết hồ sơ với tài khoản của bạn.</p>
            <a href="<?= $escape(Config::url('/tenant/profile.php')) ?>">Mở hồ sơ của tôi</a>
        </section>
    <?php else: ?>
        <section class="panel dashboard-highlight">
            <div class="dashboard-heading">
                <h2><?= $escape($profile['full_name']) ?></h2>
                <a href="<?= $escape(Config::url('/tenant/profile.php')) ?>">Hồ sơ của tôi</a>
            </div>
            <?php if ($payable !== null): ?>
                <p><strong><?= $escape($payable['invoice_code']) ?></strong> · <?= $escape($payable['building_name']) ?> · Phòng <?= $escape($payable['room_code']) ?></p>
                <p>Còn phải thu <strong><?= $escape(InvoiceController::formatVnd(InvoiceController::amountToCollect($payable))) ?></strong><?= $payable['due_date'] ? ' · Hạn ' . $escape($payable['due_date']) : '' ?></p>
                <a class="workspace-button" href="<?= $escape(Config::url('/tenant/invoices/show.php?id=' . (int) $payable['id'])) ?>">Xem hóa đơn và mã QR</a>
            <?php else: ?>
                <p><?= $invoices ? 'Số tiền cần thanh toán hiện tại là 0 ₫.' : 'Hóa đơn sẽ xuất hiện sau khi quản lý phát hành.' ?></p>
            <?php endif; ?>
        </section>

        <dl class="dashboard-stats" aria-label="Tổng quan thuê và thanh toán">
            <div class="panel"><dt>Tổng còn phải thu</dt><dd><strong><?= $escape(InvoiceController::formatVnd($totalDue)) ?></strong></dd></div>
            <div class="panel"><dt>Hóa đơn cần thanh toán</dt><dd><strong><?= count($openInvoices) ?></strong></dd></div>
            <div class="panel"><dt>Hợp đồng đang hiệu lực</dt><dd><strong><?= count($activeContracts) ?></strong></dd></div>
        </dl>

        <section class="panel">
            <div class="dashboard-heading">
                <h2>Hợp đồng đang hiệu lực</h2>
                <a href="<?= $escape(Config::url('/tenant/contracts/index.php')) ?>">Tất cả hợp đồng</a>
            </div>
            <?php if (!$activeContracts): ?>
                <p>Chưa có hợp đồng đang hiệu lực.</p>
            <?php endif; ?>
            <?php foreach ($activeContracts as $contract): ?>
                <p><strong><?= $escape($contract['building_name']) ?> · Phòng <?= $escape($contract['room_code']) ?></strong> · <?= $escape((string) $contract['contract_code']) ?> · Tiền thuê <?= $escape(InvoiceController::formatVnd($contract['agreed_rent_price'])) ?>/tháng</p>
            <?php endforeach; ?>
        </section>

        <section class="panel">
            <div class="dashboard-heading">
                <h2>Hóa đơn gần đây</h2>
                <a href="<?= $escape(Config::url('/tenant/invoices/index.php')) ?>">Tất cả hóa đơn</a>
            </div>
            <?php if (!$invoices): ?>
                <p>Chưa có hóa đơn nào được phát hành.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="workspace-table">
                        <thead><tr><th>Hóa đơn</th><th>Phòng</th><th>Kỳ</th><th>Còn phải thu</th><th>Trạng thái</th></tr></thead>
                        <tbody>
                            <?php foreach (array_slice($invoices, 0, 6) as $invoice): $status = strtoupper((string) $invoice['status']); ?>
                                <tr>
                                    <th scope="row"><a href="<?= $escape(Config::url('/tenant/invoices/show.php?id=' . (int) $invoice['id'])) ?>"><?= $escape((string) $invoice['invoice_code']) ?></a></th>
                                    <td><?= $escape($invoice['building_name']) ?> · <?= $escape($invoice['room_code']) ?></td>
                                    <td><?= (int) $invoice['billing_month'] ?>/<?= (int) $invoice['billing_year'] ?></td>
                                    <td><?= $escape(InvoiceController::formatVnd(InvoiceController::amountToCollect($invoice))) ?></td>
                                    <td><?= $escape(InvoiceController::STATUSES[$status] ?? $status) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
