<?php

use App\Core\Config;
use App\Model\Invoice;

$formatMoney = static fn (?string $amount): string => number_format((float) ($amount ?? 0), 0, ',', '.') . ' ₫';
$status = strtoupper($invoice['status'] ?? '');
$remaining = max(0.0, (float) $invoice['total_amount'] - (float) ($invoice['paid_amount'] ?? 0));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hóa đơn <?= $escape($invoice['invoice_code']) ?> | Rentifia</title>
    <link rel="stylesheet" href="<?= $escape(Config::url('/assets/css/workspace.css')) ?>">
</head>
<body>
    <header class="site-header">
        <span class="brand">Rentifia · Phiếu báo tiền phòng</span>
        <span>Chỉ đọc</span>
    </header>
    <main>
        <h1>Hóa đơn <?= $escape($invoice['invoice_code']) ?></h1>
        <section class="panel">
            <dl>
                <dt>Tòa nhà / Phòng</dt><dd><?= $escape($invoice['building_name']) ?> · <?= $escape($invoice['room_code']) ?></dd>
                <dt>Người đại diện</dt><dd><?= $escape($invoice['representative_name']) ?></dd>
                <dt>Kỳ</dt><dd>Tháng <?= (int) $invoice['billing_month'] ?>/<?= (int) $invoice['billing_year'] ?> · Hạn: <?= $escape((string) ($invoice['due_date'] ?? '—')) ?></dd>
                <dt>Tổng phải thu</dt><dd><strong><?= $escape($formatMoney($invoice['total_amount'])) ?></strong></dd>
                <dt>Đã thanh toán</dt><dd><?= $escape($formatMoney($invoice['paid_amount'])) ?></dd>
                <dt>Còn lại</dt><dd><strong><?= $escape($formatMoney((string) $remaining)) ?></strong></dd>
                <dt>Trạng thái</dt><dd><?= $escape(Invoice::STATUSES[$status] ?? $status) ?></dd>
            </dl>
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
            <?php if (!empty($invoice['bank_id']) && !empty($invoice['bank_account_no'])): ?>
                <p><strong>Thông tin chuyển khoản:</strong> <?= $escape($invoice['bank_id']) ?> · STK <?= $escape($invoice['bank_account_no']) ?> · <?= $escape($invoice['bank_account_name'] ?? '') ?> · Nội dung: <?= $escape($invoice['invoice_code']) ?></p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
