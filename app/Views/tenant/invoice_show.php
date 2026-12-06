<?php

use App\Core\Config;
use App\Model\Invoice;

$formatMoney = static fn (?string $amount): string => number_format((float) ($amount ?? 0), 0, ',', '.') . ' ₫';
$status = strtoupper($invoice['status'] ?? '');
$remaining = max(0.0, (float) $invoice['total_amount'] - (float) ($invoice['paid_amount'] ?? 0));
?>
<p><a href="<?= $escape(Config::url('/tenant/invoices')) ?>">Về danh sách hóa đơn</a></p>

<section class="panel">
    <dl>
        <dt>Tòa nhà / Phòng</dt><dd><?= $escape($invoice['building_name']) ?> · <?= $escape($invoice['room_code']) ?></dd>
        <dt>Kỳ</dt><dd>Tháng <?= (int) $invoice['billing_month'] ?>/<?= (int) $invoice['billing_year'] ?> · Hạn: <?= $escape((string) ($invoice['due_date'] ?? '—')) ?></dd>
        <dt>Tổng phải thu</dt><dd><strong><?= $escape($formatMoney($invoice['total_amount'])) ?></strong></dd>
        <dt>Đã thanh toán</dt><dd><?= $escape($formatMoney($invoice['paid_amount'])) ?></dd>
        <dt>Còn lại</dt><dd><strong><?= $escape($formatMoney((string) $remaining)) ?></strong></dd>
        <dt>Trạng thái</dt><dd><?= $escape(Invoice::STATUSES[$status] ?? $status) ?></dd>
    </dl>
    <?php if (!empty($invoice['utility_reading_id'])): ?>
        <p class="workspace-actions">
            <a href="<?= $escape(Config::url('/manager/meters/image?id=' . $invoice['utility_reading_id'] . '&type=electric')) ?>">Ảnh công tơ điện</a>
            <a href="<?= $escape(Config::url('/manager/meters/image?id=' . $invoice['utility_reading_id'] . '&type=water')) ?>">Ảnh công tơ nước</a>
        </p>
    <?php endif; ?>
    <?php if (!empty($invoice['bank_id']) && !empty($invoice['bank_account_no']) && $remaining > 0): ?>
        <div class="panel" style="margin-top: 1rem; background: #f8fbf8;">
            <h3>Thông tin chuyển khoản thanh toán</h3>
            <p>Ngân hàng: <strong><?= $escape($invoice['bank_id']) ?></strong> · Chủ TK: <strong><?= $escape($invoice['bank_account_name'] ?? '') ?></strong></p>
            <p>Số tài khoản: <strong id="t-stk"><?= $escape($invoice['bank_account_no']) ?></strong> · Số tiền: <strong><?= $escape($formatMoney((string) $remaining)) ?></strong></p>
            <p>Nội dung chuyển khoản: <strong id="t-memo"><?= $escape($invoice['invoice_code']) ?></strong></p>
            <div class="workspace-actions">
                <button type="button" class="secondary-button" onclick="navigator.clipboard?.writeText(document.getElementById('t-stk').textContent).then(() => this.textContent = 'Đã copy STK!')">Copy STK</button>
                <button type="button" class="secondary-button" onclick="navigator.clipboard?.writeText(document.getElementById('t-memo').textContent).then(() => this.textContent = 'Đã copy nội dung!')">Copy nội dung CK</button>
                <a class="secondary-button" href="<?= $escape(Config::url('/invoice?token=' . urlencode((string) $invoice['public_token']))) ?>" target="_blank" rel="noopener">Mở phiếu báo tiền</a>
            </div>
        </div>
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
                            <td><?= $escape($p['payment_method']) ?></td>
                            <td><?= $escape((string) $p['paid_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
