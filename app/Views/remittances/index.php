<?php

// Dùng cho cả Manager báo nộp và Admin đối chiếu. Các khối thao tác dựa trên vai trò controller cung
// cấp.

use App\Core\Config;
use App\Core\Form;
use App\Controllers\Domain\BuildingController;
use App\Controllers\Domain\InvoiceController;
use App\Controllers\Domain\PaymentController;
require_once __DIR__ . '/../../Controllers/Domain/PaymentController.php';

use App\Controllers\Domain\RemittanceController;

$money = [InvoiceController::class, 'formatVnd'];
$total = $balances[0] ?? [];
$csrf = Form::token();
$hasMore = count($transfers) > RemittanceController::PAGE_SIZE || count($receipts) > RemittanceController::PAGE_SIZE;
$pageUrl = static fn (int $number): string => $url . '?' . http_build_query($query + ['page' => $number]);
?>
<div class="dashboard-stack">
    <?php if ($notice !== ''): ?><p class="feedback feedback-success" role="status"><?= $escape($notice) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="feedback feedback-error" role="alert"><?= $escape($error) ?></p><?php endif; ?>

    <section class="panel">
        <form class="filter-form" method="get" action="<?= $escape($url) ?>">
            <label>Tòa nhà
                <select name="building_id">
                    <option value="">Tất cả tòa nhà trong sổ</option>
                    <?php foreach ($byBuilding as $id => $name): ?>
                        <option value="<?= (int) $id ?>"<?= $buildingId === (int) $id ? ' selected' : '' ?>><?= $escape($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="secondary-button" type="submit">Xem đối soát</button>
        </form>
    </section>

    <?php if ($isOwner): ?>
        <section class="panel" id="tai-khoan-chu-tro">
            <h2>Tài khoản chủ trọ nhận tiền nộp</h2>
            <?php if (!$ownerBankBuildings): ?>
                <p>Thêm tòa nhà để cấu hình tài khoản nhận tiền.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="workspace-table">
                        <thead><tr><th>Tòa nhà</th><th>Tài khoản nhận</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
                        <tbody>
                            <?php foreach ($ownerBankBuildings as $building): $ready = BuildingController::hasOwnerBankAccount($building); ?>
                                <tr>
                                    <th scope="row"><?= $escape($building['name'] ?? 'Tòa nhà #' . $building['id']) ?></th>
                                    <td>
                                        <?php if ($ready): ?>
                                            <?= $escape($building['bank_id']) ?> · đuôi <?= $escape(substr($building['bank_account_no'], -4)) ?> · <?= $escape($building['bank_account_name']) ?>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $ready ? 'Đã cấu hình' : 'Cần bổ sung' ?></td>
                                    <td><a href="<?= $escape(Config::url('/admin/buildings/edit.php?id=' . (int) $building['id'] . '#tai-khoan-chu-tro')) ?>"><?= $ready ? 'Sửa tài khoản' : 'Cấu hình tài khoản' ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <dl class="dashboard-stats" aria-label="Tổng hợp tiền quản lý đã thu">
        <div class="panel"><dt>Quản lý đã thu</dt><dd><strong><?= $escape($money($total['total_collected'] ?? null)) ?></strong></dd></div>
        <div class="panel"><dt>Đang chờ chủ trọ xác nhận</dt><dd><strong><?= $escape($money($total['total_pending'] ?? null)) ?></strong></dd></div>
        <div class="panel"><dt>Chủ trọ xác nhận đã nhận</dt><dd><strong><?= $escape($money($total['total_confirmed'] ?? null)) ?></strong></dd></div>
        <div class="panel dashboard-highlight"><dt>Còn cần chuyển</dt><dd><strong><?= $escape($money($total['total_available'] ?? null)) ?></strong></dd></div>
    </dl>

    <section class="panel">
        <h2>Số tiền theo quản lý và tòa nhà</h2>
        <?php if (!$balances): ?>
            <p>Phiếu thu sẽ xuất hiện ở đây khi tiền được ghi nhận do quản lý nhận.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead><tr><th>Tòa nhà</th><th>Quản lý</th><th>Đã thu</th><th>Chờ xác nhận</th><th>Chủ trọ đã nhận</th><th>Còn cần chuyển</th><?php if (!$isOwner): ?><th></th><?php endif; ?></tr></thead>
                    <tbody>
                        <?php foreach ($balances as $balance): ?>
                            <tr>
                                <th scope="row"><?= $escape($balance['building_name']) ?></th>
                                <td><?= $escape($balance['manager_name']) ?></td>
                                <td><?= $escape($money($balance['collected'])) ?></td>
                                <td><?= $escape($money($balance['pending'])) ?></td>
                                <td><?= $escape($money($balance['confirmed'])) ?></td>
                                <td><?= $escape($money($balance['available'])) ?></td>
                                <?php if (!$isOwner): ?>
                                    <td>
                                        <?php if ($balance['available'] > 0): ?>
                                            <a href="<?= $escape($url . '?building_id=' . (int) $balance['building_id'] . '#bao-chuyen') ?>">Báo chuyển tiền</a>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if (!$isOwner && $selected !== null && $selected['available'] > 0): ?>
        <section class="panel" id="bao-chuyen">
            <h2>Báo đã chuyển tiền · <?= $escape($selected['building_name']) ?></h2>
            <?php if (!BuildingController::hasOwnerBankAccount($selected)): ?>
                <p>Admin cần bổ sung tài khoản nhận tiền của chủ trọ cho tòa nhà này trước khi bạn báo chuyển.</p>
            <?php else: ?>
                <dl>
                    <dt>Tài khoản nhận của chủ trọ</dt><dd><?= $escape($selected['bank_id']) ?> · <strong><?= $escape($selected['bank_account_no']) ?></strong> · <?= $escape($selected['bank_account_name']) ?></dd>
                    <dt>Còn cần chuyển</dt><dd><?= $escape($money($selected['available'])) ?></dd>
                </dl>
                <p>Sau khi chuyển khoản qua ngân hàng, nhập số tiền, ngày chuyển và mã giao dịch trên sao kê.</p>
                <form class="management-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf) ?>">
                    <input type="hidden" name="action" value="submit">
                    <input type="hidden" name="destination_key" value="<?= $escape(RemittanceController::destinationKey($selected)) ?>">
                    <label>Số tiền đã chuyển <input name="amount" inputmode="decimal" maxlength="19" required value="<?= $escape($values['amount']) ?>"></label>
                    <label>Ngày chuyển <input name="transfer_date" type="date" required max="<?= $escape($today) ?>" value="<?= $escape($values['transfer_date']) ?>"></label>
                    <label>Mã giao dịch ngân hàng <input name="transaction_ref" maxlength="100" required value="<?= $escape($values['transaction_ref']) ?>"></label>
                    <label>Ghi chú <input name="note" maxlength="255" value="<?= $escape($values['note']) ?>"></label>
                    <button class="workspace-button" type="submit">Lưu báo chuyển tiền</button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="panel">
        <h2>Lịch sử quản lý nộp tiền</h2>
        <?php if ($isOwner && $transfers): ?><p>Đối chiếu mã giao dịch, ngày, số tiền và tài khoản nhận trên sao kê trước khi xác nhận.</p><?php endif; ?>
        <?php if (!$transfers): ?>
            <p>Chưa có báo chuyển tiền trong phạm vi này.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead><tr><th>Khoản nộp</th><th>Tòa nhà / Quản lý</th><th>Số tiền</th><th>Ngân hàng nhận</th><th>Đối soát</th></tr></thead>
                    <tbody>
                        <?php foreach (array_slice($transfers, 0, RemittanceController::PAGE_SIZE) as $transfer): ?>
                            <tr>
                                <th scope="row">#<?= (int) $transfer['id'] ?><br><?= $escape($transfer['transaction_ref']) ?><br><small>Chuyển ngày <?= $escape($transfer['transfer_date']) ?></small></th>
                                <td><?= $escape($transfer['building_name']) ?><br><?= $escape($transfer['manager_name']) ?>
                                    <?php if ($transfer['manager_note']): ?><p><?= $escape($transfer['manager_note']) ?></p><?php endif; ?>
                                </td>
                                <td><?= $escape($money($transfer['amount'])) ?></td>
                                <td><?= $escape($transfer['owner_bank_id']) ?> · <?= $escape($transfer['owner_bank_account_no']) ?><br><?= $escape($transfer['owner_bank_account_name'] ?? '') ?></td>
                                <td>
                                    <strong><?= $escape(RemittanceController::STATUSES[$transfer['status']]) ?></strong>
                                    <?php if ($transfer['reviewed_at']): ?>
                                        <p><?= $escape($transfer['reviewer_name'] ?? 'Chủ trọ') ?> · <?= $escape($transfer['reviewed_at']) ?></p>
                                        <?php if ($transfer['review_note']): ?><p><?= $escape($transfer['review_note']) ?></p><?php endif; ?>
                                    <?php elseif ($isOwner): ?>
                                        <form class="management-form" method="post">
                                            <input type="hidden" name="csrf_token" value="<?= $escape($csrf) ?>">
                                            <input type="hidden" name="remittance_id" value="<?= (int) $transfer['id'] ?>">
                                            <label>Ghi chú đối soát <input name="review_note" maxlength="255" placeholder="Điền lý do nếu từ chối"></label>
                                            <div class="workspace-actions">
                                                <button class="workspace-button" type="submit" name="action" value="CONFIRMED">Đã nhận tiền</button>
                                                <button class="secondary-button" type="submit" name="action" value="REJECTED">Từ chối</button>
                                            </div>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Phiếu thu từ khách thuê</h2>
        <?php if (!$receipts): ?>
            <p>Chưa có phiếu thu trong phạm vi này.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead><tr><th>Phiếu thu / Hóa đơn</th><th>Tòa nhà</th><th>Số tiền</th><th>Hình thức / Mã giao dịch</th><th>Bên giữ tiền</th><th>Ngày thu</th></tr></thead>
                    <tbody>
                        <?php foreach (array_slice($receipts, 0, RemittanceController::PAGE_SIZE) as $receipt): ?>
                            <tr>
                                <th scope="row"><?= $escape((string) $receipt['receipt_code']) ?><br><small><?= $escape((string) $receipt['invoice_code']) ?></small></th>
                                <td><?= $escape($receipt['building_name']) ?></td>
                                <td><?= $escape($money($receipt['amount_paid'])) ?></td>
                                <td><?= $escape(PaymentController::METHODS[$receipt['payment_method']] ?? (string) $receipt['payment_method']) ?>
                                    <?php if ($receipt['transaction_ref']): ?><br><?= $escape($receipt['transaction_ref']) ?><?php endif; ?>
                                </td>
                                <td><?= $escape(match ($receipt['recipient_role']) {
                                    'MANAGER' => $receipt['manager_name'],
                                    'OWNER' => 'Chủ trọ',
                                    default => 'Chưa đối soát',
                                }) ?></td>
                                <td><?= $escape((string) $receipt['paid_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if ($page > 1 || $hasMore): ?>
            <nav class="workspace-actions" aria-label="Phân trang giao dịch">
                <?php if ($page > 1): ?><a href="<?= $escape($pageUrl($page - 1)) ?>">Trang trước</a><?php endif; ?>
                <span>Trang <?= $page ?></span>
                <?php if ($hasMore): ?><a href="<?= $escape($pageUrl($page + 1)) ?>">Trang sau</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
