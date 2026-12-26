<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/ContractController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = ContractController::updateContract($_GET, $_POST);
} else {
    $data = ContractController::show($_GET);
}
if ($data === null) {
    return;
}
$buildingId = $data['buildingId'];
$id = $data['id'];
$contract = $data['contract'];
$errors = $data['errors'];
$members = $data['members'];
$deposits = $data['deposits'];
$contractServices = $data['contractServices'];
$buildingServices = $data['buildingServices'];
$occupantCount = $data['occupantCount'];
$selectableTenants = $data['selectableTenants'];
$notice = $data['notice'];
$listUrl = $data['listUrl'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';

// Hiển thị chi tiết hợp đồng và các biểu mẫu riêng cho cọc, thành viên, gia hạn và thanh lý.

$status = strtoupper($contract['status'] ?? '');
$formatMoney = static fn (?string $amount): string => number_format((float) ($amount ?? 0), 0, ',', '.') . ' ₫';
?>
<p class="workspace-actions">
    <a href="<?= $escape($listUrl) ?>">Về danh sách hợp đồng</a>
    <a href="<?= $escape(url('/manager/rooms/index.php?building_id=' . $buildingId)) ?>">Sơ đồ phòng</a>
    <a href="<?= $escape(url('/manager/meters/index.php?building_id=' . $buildingId)) ?>">Chốt điện nước</a>
</p>

<?php if ($notice !== ''): ?>
    <p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p>
<?php endif; ?>
<?php if ($errors): ?>
    <ul class="feedback feedback-error" role="alert">
        <?php foreach ($errors as $err): ?><li><?= $escape($err) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<section class="panel">
    <h2>Thông tin hợp đồng</h2>
    <dl>
        <dt>Mã hợp đồng</dt><dd><?= $escape($contract['contract_code']) ?></dd>
        <dt>Phòng</dt><dd><?= $escape($contract['room_code']) ?> (<?= $escape($contract['floor_name']) ?>) · Sức chứa <?= $occupantCount ?> / <?= (int) $contract['max_occupants'] ?> người</dd>
        <dt>Người đại diện</dt><dd><?= $escape($contract['representative_name']) ?> (CCCD <?= $escape($contract['representative_cccd']) ?>)</dd>
        <dt>Thời hạn</dt><dd><?= $escape((string) $contract['start_date']) ?> → <?= $escape((string) ($contract['end_date'] ?? 'Không thời hạn')) ?></dd>
        <dt>Giá thuê đã chốt</dt><dd><?= $escape($formatMoney($contract['agreed_rent_price'])) ?></dd>
        <dt>Tiền cọc</dt><dd><?= $escape($formatMoney($contract['deposit_amount'])) ?></dd>
        <dt>Chỉ số bàn giao</dt><dd>Điện: <?= (int) $contract['initial_electric_index'] ?> · Nước: <?= (int) $contract['initial_water_index'] ?></dd>
        <dt>Trạng thái</dt><dd><?= $escape(ContractController::STATUSES[$status] ?? $status) ?></dd>
        <?php if ($status === 'TERMINATED'): ?>
            <dt>Thanh lý</dt>
            <dd>Ngày <?= $escape((string) $contract['terminated_at']) ?> · Khấu trừ: <?= $escape($formatMoney($contract['deposit_deduction_amount'])) ?> · Hoàn cọc: <?= $escape($formatMoney($contract['deposit_refund_amount'])) ?><?= !empty($contract['termination_note']) ? ' · ' . $escape($contract['termination_note']) : '' ?></dd>
        <?php endif; ?>
    </dl>

    <?php if ($status === 'DRAFT'): ?>
        <!-- Gửi POST về chính trang này, giữ nguyên tham số trên URL. -->
        <form method="post" style="margin-top: 1rem;">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <input type="hidden" name="action" value="activate">
            <button class="workspace-button" type="submit">Kích hoạt hợp đồng</button>
        </form>
    <?php endif; ?>
</section>

<section class="panel" style="margin-top: 1rem;">
    <h2>Thành viên cư trú (<?= $occupantCount ?> / <?= (int) $contract['max_occupants'] ?>)</h2>
    <div class="table-scroll">
        <table class="workspace-table">
            <thead>
                <tr><th>Họ tên</th><th>CCCD</th><th>Vai trò</th><th>Trạng thái</th><th>Thao tác</th></tr>
            </thead>
            <tbody>
                <?php foreach ($members as $m): ?>
                    <tr>
                        <td><?= $escape($m['full_name']) ?></td>
                        <td><?= $escape($m['cccd']) ?></td>
                        <td><?= !empty($m['is_representative']) ? 'Người đại diện' : 'Ở ghép' ?></td>
                        <td><?= !empty($m['is_active']) ? 'Đang ở' : 'Đã rời (' . $escape((string) ($m['left_at'] ?? '')) . ')' ?></td>
                        <td>
                            <?php if ($status === 'ACTIVE' && empty($m['is_representative']) && !empty($m['is_active'])): ?>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                                    <input type="hidden" name="action" value="remove_member">
                                    <input type="hidden" name="tenant_id" value="<?= (int) $m['tenant_id'] ?>">
                                    <button class="secondary-button" type="submit">Rời phòng</button>
                                </form>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($status === 'ACTIVE' && $selectableTenants): ?>
        <form class="filter-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <input type="hidden" name="action" value="add_member">
            <label>Thêm người ở ghép
                <select name="tenant_id">
                    <?php foreach ($selectableTenants as $t): ?>
                        <option value="<?= (int) $t['id'] ?>"><?= $escape($t['full_name']) ?> (<?= $escape($t['cccd']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="workspace-button" type="submit">Thêm vào phòng</button>
        </form>
    <?php endif; ?>
</section>

<section class="panel" style="margin-top: 1rem;">
    <h2>Dịch vụ cố định & tiện ích theo hợp đồng</h2>
    <?php if ($contractServices): ?>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead><tr><th>Dịch vụ</th><th>Đơn giá</th><th>Số lượng</th><th>Đơn vị</th><th>Thao tác</th></tr></thead>
                <tbody>
                    <?php foreach ($contractServices as $cs): ?>
                        <tr>
                            <td><?= $escape($cs['name']) ?></td>
                            <td><?= $escape($formatMoney($cs['current_price'])) ?></td>
                            <td><?= (int) $cs['quantity'] ?></td>
                            <td><?= $escape($cs['unit']) ?></td>
                            <td>
                                <?php if (in_array($status, ['ACTIVE', 'DRAFT'], true)): ?>
                                    <form method="post" action="<?= $escape(url('/manager/contracts/services.php')) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
                                        <input type="hidden" name="building_id" value="<?= $buildingId ?>">
                                        <input type="hidden" name="contract_id" value="<?= $id ?>">
                                        <input type="hidden" name="service_id" value="<?= (int) $cs['service_id'] ?>">
                                        <input type="hidden" name="action" value="remove">
                                        <button class="secondary-button" type="submit">Gỡ</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>Chưa đăng ký dịch vụ cố định nào.</p>
    <?php endif; ?>

    <?php if (in_array($status, ['ACTIVE', 'DRAFT'], true) && $buildingServices): ?>
        <form class="filter-form" method="post" action="<?= $escape(url('/manager/contracts/services.php')) ?>" style="margin-top: .75rem;">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <input type="hidden" name="building_id" value="<?= $buildingId ?>">
            <input type="hidden" name="contract_id" value="<?= $id ?>">
            <label>Dịch vụ
                <select name="service_id">
                    <?php foreach ($buildingServices as $bs): ?>
                        <option value="<?= (int) $bs['id'] ?>"><?= $escape($bs['name']) ?> (<?= $escape($formatMoney($bs['current_price'])) ?> / <?= $escape($bs['unit']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Số lượng <input name="quantity" type="number" min="1" max="100" value="1" style="width:5rem;"></label>
            <button class="workspace-button" type="submit">Đăng ký dịch vụ</button>
        </form>
    <?php endif; ?>
</section>

<section class="panel" style="margin-top: 1rem;">
    <h2>Biên nhận cọc hợp đồng</h2>
    <?php if ($deposits): ?>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead><tr><th>Mã phiếu</th><th>Số tiền</th><th>Hình thức</th><th>Ngày thu</th><th>Người xác nhận</th><th>Ghi chú</th></tr></thead>
                <tbody>
                    <?php foreach ($deposits as $d): ?>
                        <tr>
                            <td><?= $escape($d['receipt_code']) ?></td>
                            <td><?= $escape($formatMoney($d['amount'])) ?></td>
                            <td><?= $escape($d['payment_method']) ?></td>
                            <td><?= $escape((string) $d['paid_at']) ?></td>
                            <td><?= $escape($d['confirmer_name'] ?? '—') ?></td>
                            <td><?= $escape($d['note'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>Chưa có biên nhận cọc.</p>
    <?php endif; ?>

    <?php if (in_array($status, ['ACTIVE', 'DRAFT'], true)): ?>
        <form class="management-form" method="post" style="margin-top: .75rem;">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <input type="hidden" name="action" value="record_deposit">
            <label>Số tiền cọc bổ sung <input name="amount" required inputmode="decimal"></label>
            <label>Hình thức
                <select name="payment_method">
                    <option value="CASH">Tiền mặt</option>
                    <option value="BANK_TRANSFER">Chuyển khoản</option>
                </select>
            </label>
            <label>Mã giao dịch (nếu có) <input name="transaction_ref" maxlength="100"></label>
            <label>Ghi chú <input name="note" maxlength="255"></label>
            <button class="secondary-button" type="submit">Ghi biên nhận cọc</button>
        </form>
    <?php endif; ?>
</section>

<?php if ($status === 'ACTIVE'): ?>
    <section class="panel" style="margin-top: 1rem;">
        <h2>Gia hạn hợp đồng</h2>
        <form class="management-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <input type="hidden" name="action" value="renew">
            <label>Ngày kết thúc mới <input name="new_end_date" type="date" required></label>
            <label>Giá thuê mới (để trống nếu giữ nguyên) <input name="new_rent_price" inputmode="decimal"></label>
            <button class="workspace-button" type="submit">Gia hạn</button>
        </form>
    </section>
<?php endif; ?>

<?php if (in_array($status, ['ACTIVE', 'DRAFT'], true)): ?>
    <section class="panel" style="margin-top: 1rem;">
        <h2>Thanh lý hợp đồng</h2>
        <form class="management-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape(Form::token()) ?>">
            <input type="hidden" name="action" value="terminate">
            <label>Ngày thanh lý <input name="terminated_at" type="date" required value="<?= $escape(date('Y-m-d')) ?>"></label>
            <label>Số tiền khấu trừ từ tiền cọc (đồng) <input name="deposit_deduction_amount" inputmode="decimal" value="0"></label>
            <label>Ghi chú quyết toán <input name="termination_note" maxlength="255"></label>
            <label class="checkbox-label">
                <input type="checkbox" name="archive_on_terminate" value="1">
                Lưu trữ hồ sơ người đại diện &amp; khóa tài khoản ngay (nếu không còn hợp đồng khác)
            </label>
            <button class="workspace-button danger-button" type="submit">Xác nhận thanh lý</button>
        </form>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
