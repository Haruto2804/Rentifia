<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/InvoiceController.php';

// Nút xem nháp và phát hành gửi cùng một URL. Giá trị POST action chọn thao tác trong controller.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = InvoiceController::processInvoices($_GET, $_POST);
} else {
    $data = InvoiceController::index($_GET);
}
if ($data === null) {
    return;
}
$buildings = $data['buildings'];
$buildingId = $data['buildingId'];
$building = $data['building'];
$showAllPeriods = $data['showAllPeriods'];
$month = $data['month'];
$year = $data['year'];
$status = $data['status'];
$preview = $data['preview'];
$buildingPreview = $data['buildingPreview'];
$errors = $data['errors'];
$contracts = $data['contracts'];
$invoices = $data['invoices'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Hiển thị bản tính nháp và hóa đơn đã phát hành theo tòa và kỳ trước khi quản lý thao tác.

$invoicesUrl = url('/manager/invoices/index.php');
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
                    <?php foreach (InvoiceController::STATUSES as $k => $label): ?>
                        <option value="<?= $escape($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="secondary-button" type="submit">Lọc</button>
            <a class="secondary-button" href="<?= $escape(url("/manager/invoices/index.php?building_id={$buildingId}&period=all" . ($status !== '' ? '&status=' . $status : ''))) ?>">Xem tất cả kỳ</a>
        </form>

        <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
        <form class="filter-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <input type="hidden" name="billing_month" value="<?= $month ?>">
            <input type="hidden" name="billing_year" value="<?= $year ?>">
            <label class="checkbox-label">
                <input type="checkbox" name="send_email" value="1">
                Gửi email kèm VietQR
            </label>
            <button class="secondary-button" type="submit" name="action" value="preview_building">Xem nháp cả tòa nhà</button>
            <button class="workspace-button" type="submit" name="action" value="issue_building">Phát hành hàng loạt kỳ <?= $month ?>/<?= $year ?></button>
        </form>
    </section>

    <?php if ($buildingPreview !== null): ?>
        <section class="panel" style="margin-top: 1rem; background: #f8fbf8;">
            <h2>Bảng nháp hóa đơn cả tòa nhà (Kỳ <?= $month ?>/<?= $year ?>)</h2>
            <?php if (!$buildingPreview): ?>
                <p>Không có hợp đồng đang hiệu lực trong tòa nhà.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="workspace-table">
                        <thead><tr><th>Phòng</th><th>Cư dân</th><th>Trạng thái kỳ</th><th>Phòng + DV</th><th>Điện nước</th><th>Nợ cũ</th><th>Dự kiến tổng thu</th></tr></thead>
                        <tbody>
                            <?php foreach ($buildingPreview as $item):
                                $c = $item['contract'];
                                $st = $item['status'];
                            ?>
                                <tr>
                                    <td><?= $escape($c['room_code']) ?></td>
                                    <td><?= $escape($c['representative_name']) ?></td>
                                    <td>
                                        <?php if ($st === 'ALREADY_ISSUED'): ?>
                                            <span class="badge-pill">Đã phát hành (<?= $escape($item['existing']['invoice_code']) ?>)</span>
                                        <?php elseif ($st === 'MISSING_METER'): ?>
                                            <span class="badge-pill is-warn">Chưa chốt điện nước</span>
                                        <?php elseif ($st === 'ERROR'): ?>
                                            <span class="field-error"><?= $escape($item['error']) ?></span>
                                        <?php else: ?>
                                            <span class="badge-pill">Sẵn sàng</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($item['calc'] !== null): ?>
                                        <td><?= $escape($formatMoney((string) ((float) $item['calc']['room_amount'] + (float) $item['calc']['service_amount']))) ?></td>
                                        <td><?= $escape($formatMoney($item['calc']['utility_amount'])) ?></td>
                                        <td><?= $escape($formatMoney($item['calc']['previous_debt'])) ?></td>
                                        <td><strong><?= $escape($formatMoney($item['calc']['total_amount'])) ?></strong></td>
                                    <?php elseif ($item['existing'] !== null): ?>
                                        <td colspan="3">—</td>
                                        <td><?= $escape($formatMoney($item['existing']['total_amount'])) ?></td>
                                    <?php else: ?>
                                        <td colspan="4">—</td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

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
                <label class="checkbox-label">
                    <input type="checkbox" name="send_email" value="1">
                    Gửi email kèm VietQR khi phát hành
                </label>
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
                                <td><?= $escape(InvoiceController::STATUSES[$st] ?? $st) ?></td>
                                <td><a href="<?= $escape(url('/manager/invoices/show.php?id=' . $inv['id'])) ?>">Chi tiết & Thu tiền</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
