<?php

// Hiển thị khoản phải thu, QR, lịch sử phiếu và biểu mẫu thu tiền hoặc gửi thông báo.

use App\Core\Config;
use App\Core\Form;
use App\Model\Invoice;
use App\Model\Payment;
use App\Services\InvoiceVietQr;

$formatMoney = [Invoice::class, 'formatVnd'];
$status = strtoupper($invoice['status'] ?? '');
$sandboxSimulationUrl = InvoiceVietQr::sandboxSimulationUrl($invoice);
$remaining = $invoice['remaining_amount'];
$usesOwnerBank = Invoice::usesOwnerBankAccount($invoice);
$canRecordTransfer = !$usesOwnerBank || ($role === 'admin' && Invoice::hasReceivingBankAccount($invoice));
$zaloUnavailable = $zaloSetupError ?? match (true) {
    Invoice::amountToCollect($invoice) === null => 'Zalo chỉ gửi thông báo cho hóa đơn còn phải thu.',
    $zaloPhone === null => 'Thêm số di động hợp lệ vào hồ sơ người đại diện để gửi Zalo.',
    default => null,
};
?>
<div class="workspace-actions">
    <a href="<?= $escape($listUrl) ?>">Về danh sách hóa đơn</a>
    <a href="<?= $escape($publicUrl) ?>" target="_blank" rel="noopener">Link công khai (chỉ đọc)</a>
    <button type="button" class="secondary-button" data-url="<?= $escape($fullPublicUrl) ?>" onclick="navigator.clipboard?.writeText(this.dataset.url).then(() => this.textContent = 'Đã copy link!')">Copy link gửi khách</button>
    <?php if ($sandboxSimulationUrl !== null): ?>
        <a class="workspace-button" href="<?= $escape($sandboxSimulationUrl) ?>" target="_blank" rel="noopener noreferrer">Mô phỏng thanh toán trên SePay</a>
    <?php endif; ?>
    <form method="post" class="workspace-actions">
        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
        <button type="submit" class="secondary-button" name="action" value="notify">Gửi email thông báo</button>
        <button type="submit" class="secondary-button" name="action" value="notify_zalo"<?= $zaloUnavailable !== null || $zaloNotification !== null ? ' disabled' : '' ?>>
            <?= $zaloMode === 'development' ? 'Gửi Zalo thử nghiệm' : 'Gửi qua Zalo (có phí)' ?>
        </button>
    </form>
</div>

<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <p class="feedback feedback-error" role="alert"><?= $escape($error) ?></p>
<?php endif; ?>

<section class="panel">
    <h2>Tổng quan hóa đơn <?= $escape($invoice['invoice_code']) ?></h2>
    <dl>
        <dt>Tòa nhà / Phòng</dt><dd><?= $escape($invoice['building_name']) ?> · <?= $escape($invoice['room_code']) ?> (<?= $escape($invoice['floor_name']) ?>)</dd>
        <dt>Người đại diện</dt><dd><?= $escape($invoice['representative_name']) ?> · HĐ <?= $escape($invoice['contract_code']) ?></dd>
        <dt>Email</dt><dd><?= $escape($invoice['representative_email'] ?: 'Chưa nhập') ?></dd>
        <dt>Số điện thoại</dt><dd><?= $escape($invoice['representative_phone'] ?: 'Chưa nhập') ?></dd>
        <dt>Kỳ hóa đơn</dt><dd>Tháng <?= (int) $invoice['billing_month'] ?>/<?= (int) $invoice['billing_year'] ?> (Hạn: <?= $escape((string) ($invoice['due_date'] ?? '—')) ?>)</dd>
        <dt>Tổng phải thu</dt><dd><strong><?= $escape($formatMoney($invoice['total_amount'])) ?></strong></dd>
        <dt>Đã thu</dt><dd><?= $escape($formatMoney($invoice['paid_amount'])) ?></dd>
        <dt>Còn phải thu</dt><dd><strong><?= $escape($formatMoney($invoice['remaining_amount'])) ?></strong></dd>
        <dt>Trạng thái</dt><dd><?= $escape(Invoice::STATUSES[$status] ?? $status) ?></dd>
        <?php if (Invoice::amountToCollect($invoice) !== null && Invoice::hasReceivingBankAccount($invoice)): ?>
            <dt><?= $escape(Invoice::receivingBankLabel($invoice)) ?></dt><dd><?= $escape($invoice['bank_id']) ?> · <?= $escape($invoice['bank_account_no']) ?> · <?= $escape($invoice['bank_account_name'] ?? '') ?></dd>
            <dt>Nội dung chuyển khoản</dt><dd><?= $escape(InvoiceVietQr::transferMemo($invoice)) ?></dd>
        <?php elseif (Invoice::amountToCollect($invoice) !== null): ?>
            <dt>Tài khoản nhận chuyển khoản</dt>
            <dd>
                <?php if ($usesOwnerBank): ?>
                    Admin cần cấu hình tài khoản chủ trọ để phát mã VietQR.
                    <?php if ($role === 'admin'): ?><a href="<?= $escape(Config::url('/admin/buildings/edit?id=' . (int) $invoice['building_id'] . '#tai-khoan-chu-tro')) ?>">Mở cấu hình</a><?php endif; ?>
                <?php else: ?>
                    Quản lý phụ trách cần cấu hình tài khoản nhận tiền của hóa đơn này.
                    <?php if ($role === 'manager'): ?><a href="<?= $escape(Config::url('/manager/bank-account')) ?>">Mở cấu hình</a><?php endif; ?>
                <?php endif; ?>
            </dd>
        <?php endif; ?>
    </dl>
    <?php if ($zaloNotification !== null): ?>
        <?php if ($zaloNotification['message_id'] !== null): ?>
            <p>Zalo đã tiếp nhận yêu cầu. Mã tin <strong><?= $escape($zaloNotification['message_id']) ?></strong>.</p>
        <?php else: ?>
            <p>Đang chờ xác định kết quả gửi Zalo. Mã đối soát <strong><?= $escape($zaloNotification['tracking_id']) ?></strong>.</p>
        <?php endif; ?>
    <?php elseif ($zaloUnavailable !== null): ?>
        <p><?= $escape($zaloUnavailable) ?></p>
    <?php endif; ?>
</section>

<section class="panel" style="margin-top: 1rem;">
    <h2>Chi tiết khoản thu (đơn giá đã chốt)</h2>
    <div class="table-scroll">
        <table class="workspace-table">
            <thead><tr><th>Khoản mục</th><th>Chỉ số cũ</th><th>Chỉ số mới</th><th>Số lượng</th><th>Đơn giá chốt</th><th>Thành tiền</th></tr></thead>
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
    <p>Nợ chuyển kỳ: <?= $escape($formatMoney($invoice['previous_debt'])) ?> · Giảm trừ: <?= $escape($formatMoney($invoice['discount_or_deduction'])) ?></p>
</section>

<section class="panel" style="margin-top: 1rem;">
    <h2>Lịch sử phiếu thu</h2>
    <?php if ($payments): ?>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead><tr><th>Mã phiếu thu</th><th>Số tiền</th><th>Hình thức</th><th>Mã giao dịch</th><th>Ngày thu</th><th>Bên giữ tiền</th><th>Người xác nhận</th><th>Ghi chú</th></tr></thead>
                <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td><?= $escape($p['receipt_code']) ?></td>
                            <td><?= $escape($formatMoney($p['amount_paid'])) ?></td>
                            <td><?= $escape(Payment::METHODS[$p['payment_method']] ?? $p['payment_method']) ?></td>
                            <td><?= $escape($p['transaction_ref'] ?? '—') ?></td>
                            <td><?= $escape((string) $p['paid_at']) ?></td>
                            <td><?= $escape(match ($p['recipient_role']) {
                                'MANAGER' => $p['recipient_manager_name'] ?? 'Quản lý',
                                'OWNER' => 'Chủ trọ',
                                default => 'Chưa đối soát',
                            }) ?></td>
                            <td><?= $escape($p['confirmer_name'] ?? ($p['payment_method'] === 'SEPAY' ? 'Tự động qua SePay' : '—')) ?></td>
                            <td><?= $escape($p['note'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>Chưa có phiếu thu nào.</p>
    <?php endif; ?>

    <?php if (Invoice::amountToCollect($invoice) !== null): ?>
        <form class="management-form" method="post" action="<?= $escape(Config::url('/manager/payments/record')) ?>" style="margin-top: .75rem;">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <input type="hidden" name="invoice_id" value="<?= (int) $invoice['id'] ?>">
            <label>Số tiền thu (tối đa <?= $escape($formatMoney($invoice['remaining_amount'])) ?>)
                <input id="pay-amount" name="amount_paid" required inputmode="decimal" value="<?= $escape($invoice['remaining_amount']) ?>">
            </label>
            <div class="workspace-actions">
                <button type="button" class="secondary-button" data-amount="<?= $escape($invoice['remaining_amount']) ?>" onclick="document.getElementById('pay-amount').value=this.dataset.amount">Đóng đủ 100%</button>
                <button type="button" class="secondary-button" onclick="document.getElementById('pay-amount').value='<?= number_format(round($remaining / 2, 0), 2, '.', '') ?>'">Đóng 50%</button>
            </div>
            <label>Hình thức thu
                <select name="payment_method">
                    <option value="CASH">Tiền mặt (CASH)</option>
                    <?php if ($canRecordTransfer): ?>
                        <option value="BANK_TRANSFER">Chuyển khoản xác nhận thủ công (BANK_TRANSFER)</option>
                    <?php endif; ?>
                </select>
            </label>
            <?php if ($canRecordTransfer): ?>
                <label>Mã giao dịch trên sao kê (với chuyển khoản) <input name="transaction_ref" maxlength="100"></label>
            <?php elseif ($role === 'manager'): ?>
                <p>Admin xác nhận các khoản chuyển vào tài khoản chủ trọ.</p>
            <?php endif; ?>
            <?php if (Invoice::hasDifferentPreviousBankAccount($invoice)): ?>
                <label>Tài khoản thực nhận theo sao kê (với chuyển khoản)
                    <select name="bank_destination">
                        <option value="">Chọn tài khoản thực nhận</option>
                        <option value="MANAGER">Tài khoản quản lý trên hóa đơn · đuôi <?= $escape(substr($invoice['bank_account_no'], -4)) ?></option>
                        <option value="PREVIOUS">Tài khoản ghi trong thông báo cũ · đuôi <?= $escape(substr($invoice['legacy_bank_account_no'], -4)) ?></option>
                    </select>
                </label>
            <?php endif; ?>
            <label>Ghi chú <input name="note" maxlength="255"></label>
            <button class="workspace-button" type="submit">Ghi nhận phiếu thu</button>
        </form>
    <?php endif; ?>
</section>
