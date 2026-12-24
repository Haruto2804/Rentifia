<?php

use App\Controllers\Tenant\PortalController;
use App\Core\Config;
use App\Controllers\Domain\InvoiceController;
use App\Controllers\Domain\PaymentController;
use App\Services\InvoiceVietQr;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/Tenant/PortalController.php';
require_once __DIR__ . '/../../../Controllers/Domain/PaymentController.php';
$data = PortalController::invoiceShow();
if ($data === null) {
    return;
}
extract($data, EXTR_SKIP);

require __DIR__ . '/../../layouts/header.php';

// Hiển thị một hóa đơn đã kiểm tra quyền xem, số còn phải thu, VietQR và liên kết thử nếu phù hợp.

// View chỉ định dạng số liệu và chuẩn bị liên kết. controller quyết định hóa đơn còn được thu hay không.
$formatMoney = [InvoiceController::class, 'formatVnd'];
$status = strtoupper($invoice['status'] ?? '');
$remaining = InvoiceController::amountToCollect($invoice);
?>
<p><a href="<?= $escape(Config::url('/tenant/invoices/index.php')) ?>">Về danh sách hóa đơn</a></p>

<section class="panel">
    <dl>
        <dt>Tòa nhà / Phòng</dt><dd><?= $escape($invoice['building_name']) ?> · <?= $escape($invoice['room_code']) ?></dd>
        <dt>Kỳ</dt><dd>Tháng <?= (int) $invoice['billing_month'] ?>/<?= (int) $invoice['billing_year'] ?> · Hạn: <?= $escape((string) ($invoice['due_date'] ?? '—')) ?></dd>
        <dt>Tổng phải thu</dt><dd><strong><?= $escape($formatMoney($invoice['total_amount'])) ?></strong></dd>
        <dt>Đã thanh toán</dt><dd><?= $escape($formatMoney($invoice['paid_amount'])) ?></dd>
        <dt>Còn phải thu</dt><dd><strong><?= $escape($formatMoney($remaining)) ?></strong></dd>
        <dt>Trạng thái</dt><dd><?= $escape(InvoiceController::STATUSES[$status] ?? $status) ?></dd>
    </dl>
    <?php if (!empty($invoice['utility_reading_id'])): ?>
        <p class="workspace-actions">
            <a href="<?= $escape(Config::url('/manager/meters/image.php?id=' . $invoice['utility_reading_id'] . '&type=electric')) ?>">Ảnh công tơ điện</a>
            <a href="<?= $escape(Config::url('/manager/meters/image.php?id=' . $invoice['utility_reading_id'] . '&type=water')) ?>">Ảnh công tơ nước</a>
        </p>
    <?php endif; ?>
    <?php if ($remaining !== null && InvoiceController::hasReceivingBankAccount($invoice)): ?>
        <div class="panel" style="margin-top: 1rem; background: #f8fbf8;">
            <h3><?= $escape(InvoiceController::receivingBankLabel($invoice)) ?></h3>
            <?php if ($paymentQr !== null): ?>
                <img src="data:image/png;base64,<?= base64_encode($paymentQr) ?>" alt="Mã VietQR chuyển khoản số tiền còn phải thu" width="248" height="248" style="max-width:100%;height:auto;">
            <?php endif; ?>
            <p>Ngân hàng: <strong><?= $escape($invoice['bank_id']) ?></strong> · Chủ TK: <strong><?= $escape($invoice['bank_account_name'] ?? '') ?></strong></p>
            <p>Số tài khoản: <strong id="t-stk"><?= $escape($invoice['bank_account_no']) ?></strong> · Số tiền: <strong><?= $escape($formatMoney($remaining)) ?></strong></p>
            <p>Nội dung chuyển khoản: <strong id="t-memo"><?= $escape(InvoiceVietQr::transferMemo($invoice)) ?></strong></p>
            <div class="workspace-actions">
                <button type="button" class="secondary-button" onclick="navigator.clipboard?.writeText(document.getElementById('t-stk').textContent).then(() => this.textContent = 'Đã copy STK!')">Copy STK</button>
                <button type="button" class="secondary-button" onclick="navigator.clipboard?.writeText(document.getElementById('t-memo').textContent).then(() => this.textContent = 'Đã copy nội dung!')">Copy nội dung CK</button>
                <a class="secondary-button" href="<?= $escape(Config::url('/invoice.php?token=' . urlencode((string) $invoice['public_token']))) ?>" target="_blank" rel="noopener">Mở phiếu báo tiền</a>
            </div>
        </div>
    <?php elseif ($remaining !== null): ?>
        <p>Hóa đơn đang chờ thông tin tài khoản chuyển khoản.</p>
    <?php endif; ?>
</section>

<section class="panel" style="margin-top: 1rem;">
    <h2>Chi tiết khoản thu</h2>
    <div class="table-scroll">
        <table class="workspace-table">
            <thead><tr><th>Khoản mục</th><th>Cũ</th><th>Mới</th><th>SL</th><th>Đơn giá</th><th>Thành tiền</th></tr></thead>
            <tbody>
                <?php foreach ($details as $d): ?>
                    <tr>
                        <td><?= $escape($d['item_name']) ?></td>
                        <td><?= $escape((string) ($d['old_index'] ?? '—')) ?></td>
                        <td><?= $escape((string) ($d['new_index'] ?? '—')) ?></td>
                        <td><?= $escape((string) $d['quantity']) ?></td>
                        <td><?= $escape($formatMoney($d['unit_price_snapshot'])) ?></td>
                        <td><?= $escape($formatMoney($d['subtotal'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($payments): ?>
    <section class="panel" style="margin-top: 1rem;">
        <h2>Phiếu thu đã ghi nhận</h2>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead><tr><th>Mã phiếu</th><th>Số tiền</th><th>Hình thức</th><th>Ngày thu</th></tr></thead>
                <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td><?= $escape($p['receipt_code']) ?></td>
                            <td><?= $escape($formatMoney($p['amount_paid'])) ?></td>
                            <td><?= $escape(PaymentController::METHODS[$p['payment_method']] ?? $p['payment_method']) ?></td>
                            <td><?= $escape((string) $p['paid_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
