<?php

use App\Core\Config;
use App\Core\Form;
use App\Model\Invoice;

$invoicesUrl = Config::url('/manager/invoices');
$formatMoney = static fn (?string $amount): string => number_format((float) ($amount ?? 0), 0, ',', '.') . ' ₫';
?>
<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($errors): ?>
    <ul class="feedback feedback-error" role="alert">
        <?php foreach ($errors as $err): ?><li><?= $escape($err) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if ($building === null): ?>
    <p class="panel">Bạn chưa có tòa nhà trong phạm vi quản lý.</p>
<?php else: ?>
    <section class="panel room-filters">
        <form class="filter-form" method="get" action="<?= $escape($invoicesUrl) ?>">
            <label>Tòa nhà
                <select name="building_id">
                    <?php foreach ($buildings as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $buildingId === (int) $item['id'] ? ' selected' : '' ?>>
                            <?= $escape($item['name'] ?? 'Tòa nhà') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Tháng <input type="number" name="month" min="1" max="12" value="<?= $month ?>" style="width:5rem;"></label>
            <label>Năm <input type="number" name="year" min="2000" max="2100" value="<?= $year ?>" style="width:6rem;"></label>
            <label>Trạng thái
                <select name="status">
                    <option value="">Tất cả</option>
                    <?php foreach (Invoice::STATUSES as $k => $label): ?>
                        <option value="<?= $escape($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="secondary-button" type="submit">Lọc</button>
            <a class="secondary-button" href="<?= $escape(Config::url("/manager/invoices?building_id={$buildingId}&period=all" . ($status !== '' ? '&status=' . $status : ''))) ?>">Xem tất cả kỳ</a>
        </form>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <input type="hidden" name="action" value="issue_building">
            <input type="hidden" name="billing_month" value="<?= $month ?>">
            <input type="hidden" name="billing_year" value="<?= $year ?>">
            <button class="workspace-button" type="submit">Phát hành hàng loạt kỳ <?= $month ?>/<?= $year ?></button>
        </form>
    </section>

    <section class="panel" style="margin-top: 1rem;">
        <h2>Tính thử / Phát hành từng hợp đồng (Kỳ <?= $month ?>/<?= $year ?>)</h2>
        <?php if (!$contracts): ?>
            <p>Không có hợp đồng đang hiệu lực.</p>
        <?php else: ?>
            <form class="management-form" method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                <input type="hidden" name="billing_month" value="<?= $month ?>">
                <input type="hidden" name="billing_year" value="<?= $year ?>">

                <label>Hợp đồng
                    <select name="contract_id" required>
                        <?php foreach ($contracts as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"<?= ($preview['contract']['id'] ?? null) == $c['id'] ? ' selected' : '' ?>>
                                <?= $escape($c['room_code']) ?> · <?= $escape($c['contract_code']) ?> (<?= $escape($c['representative_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Số ngày ở thực tế (để trống = trọn tháng) <input name="actual_stay_days" type="number" min="1" max="31" value="<?= $escape((string) ($preview['actual_stay_days'] ?? '')) ?>"></label>
                <label>Giảm trừ / Khấu trừ (đồng) <input name="discount_or_deduction" inputmode="decimal" value="<?= $escape((string) ($preview['discount_or_deduction'] ?? '0')) ?>"></label>
                <label>Hạn thanh toán <input name="due_date" type="date"></label>
                <div class="workspace-actions">
                    <button class="secondary-button" type="submit" name="action" value="preview">Tính thử (Chưa phát hành)</button>
                    <button class="workspace-button" type="submit" name="action" value="issue_one">Phát hành hóa đơn</button>
                </div>
            </form>
        <?php endif; ?>

        <?php if ($preview !== null): ?>
            <div class="panel" style="margin-top: 1rem; background: #f8fbf8;">
                <h3>Kết quả tính thử (Chưa lưu CSDL)</h3>
                <p>Tiền phòng: <?= $escape($formatMoney($preview['room_amount'])) ?> · Điện nước: <?= $escape($formatMoney($preview['utility_amount'])) ?> · Dịch vụ: <?= $escape($formatMoney($preview['service_amount'])) ?> · Nợ cũ: <?= $escape($formatMoney($preview['previous_debt'])) ?> · Giảm trừ: <?= $escape($formatMoney($preview['discount_or_deduction'])) ?></p>
                <p><strong>Tổng phải thu: <?= $escape($formatMoney($preview['total_amount'])) ?></strong></p>
                <div class="table-scroll">
                    <table class="workspace-table">
                        <thead><tr><th>Khoản mục</th><th>Cũ</th><th>Mới</th><th>Số lượng</th><th>Đơn giá</th><th>Thành tiền</th></tr></thead>
                        <tbody>
                            <?php foreach ($preview['details'] as $d): ?>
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
            </div>
        <?php endif; ?>
    </section>

    <section class="panel" style="margin-top: 1rem;">
        <h2><?= $showAllPeriods ? 'Danh sách toàn bộ hóa đơn' : "Danh sách hóa đơn kỳ {$month}/{$year}" ?></h2>
        <?php if (!$invoices): ?>
            <p>Chưa có hóa đơn phù hợp bộ lọc.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead>
                        <tr><th>Mã hóa đơn</th><th>Kỳ</th><th>Phòng</th><th>Cư dân</th><th>Tổng phải thu</th><th>Đã thu</th><th>Còn thu</th><th>Trạng thái</th><th>Thao tác</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($invoices as $inv):
                            $rem = max(0, (float) $inv['total_amount'] - (float) ($inv['paid_amount'] ?? 0));
                            $st = strtoupper($inv['status'] ?? '');
                        ?>
                            <tr>
                                <td><?= $escape($inv['invoice_code']) ?></td>
                                <td><?= (int) $inv['billing_month'] ?>/<?= (int) $inv['billing_year'] ?></td>
                                <td><?= $escape($inv['room_code']) ?></td>
                                <td><?= $escape($inv['representative_name']) ?></td>
                                <td><?= $escape($formatMoney($inv['total_amount'])) ?></td>
                                <td><?= $escape($formatMoney($inv['paid_amount'])) ?></td>
                                <td><?= $escape($formatMoney((string) $rem)) ?></td>
                                <td><?= $escape(Invoice::STATUSES[$st] ?? $st) ?></td>
                                <td><a href="<?= $escape(Config::url('/manager/invoices/show?id=' . $inv['id'])) ?>">Chi tiết & Thu tiền</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
