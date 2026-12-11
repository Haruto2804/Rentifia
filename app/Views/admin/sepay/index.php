<?php

// Admin xem báo có và lý do chưa khớp. View dùng thông tin phân trang có sẵn từ controller.

use App\Core\Config;
use App\Model\Invoice;

$pageUrl = static fn (int $number): string => Config::url('/admin/sepay?' . http_build_query([
    'status' => $reviewOnly ? 'review' : 'all',
    'page' => $number,
]));
?>
<section class="panel">
    <h2>Báo có SePay</h2>
    <?php if (!$configured): ?>
        <p>Chưa cấu hình khóa xác thực webhook SePay.</p>
    <?php endif; ?>
    <div class="workspace-actions">
        <a href="<?= $escape(Config::url('/admin/sepay')) ?>"<?= $reviewOnly ? '' : ' aria-current="page"' ?>>Tất cả</a>
        <a href="<?= $escape(Config::url('/admin/sepay?status=review')) ?>"<?= $reviewOnly ? ' aria-current="page"' : '' ?>>Cần kiểm tra</a>
    </div>
    <?php if (!$transfers): ?>
        <p><?= $reviewOnly ? 'Không có báo có cần kiểm tra trên trang này.' : 'Chưa có báo có trên trang này.' ?></p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead>
                    <tr><th>Thời gian ngân hàng</th><th>Tài khoản nhận</th><th>Số tiền</th><th>Nội dung</th><th>Hóa đơn</th><th>Kết quả</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($transfers as $transfer): ?>
                        <tr>
                            <td><?= $escape($transfer['transaction_at']) ?></td>
                            <td>
                                <?= $escape($transfer['gateway']) ?> · đuôi <?= $escape(substr($transfer['account_number'], -4)) ?>
                                <?php if ($transfer['sub_account'] !== ''): ?>
                                    <br>VA/TKP · đuôi <?= $escape(substr($transfer['sub_account'], -4)) ?>
                                <?php endif; ?>
                            </td>
                            <td><?= $escape(Invoice::formatVnd($transfer['amount'])) ?></td>
                            <td><?= $escape($transfer['content']) ?><br><small>Mã giao dịch <?= $escape($transfer['bank_reference'] ?: '—') ?></small></td>
                            <td>
                                <?php if ($transfer['invoice_id'] !== null): ?>
                                    <a href="<?= $escape(Config::url('/manager/invoices/show?id=' . (int) $transfer['invoice_id'])) ?>"><?= $escape($transfer['invoice_code']) ?></a>
                                    <br><?= $escape($transfer['building_name'] ?? '') ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($transfer['payment_id'] !== null): ?>
                                    Đã ghi nhận · <?= $escape($transfer['receipt_code'] ?? '') ?>
                                <?php else: ?>
                                    <strong>Cần kiểm tra</strong><br><?= $escape($transfer['review_reason'] ?? '') ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($page > 1 || $hasNextPage): ?>
        <nav class="workspace-actions" aria-label="Trang giao dịch SePay">
            <?php if ($page > 1): ?><a href="<?= $escape($pageUrl($page - 1)) ?>">Trang trước</a><?php endif; ?>
            <?php if ($hasNextPage): ?><a href="<?= $escape($pageUrl($page + 1)) ?>">Trang sau</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
