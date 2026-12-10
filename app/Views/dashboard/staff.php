<?php

use App\Core\Config;
use App\Model\Invoice;

$totals = $report['totals'];
$occupancyRate = max(0, min(100, (float) $totals['occupancy_rate']));
$remittanceUrl = Config::url('/' . $role . '/remittances' . ($buildingId === null ? '' : '?building_id=' . $buildingId));
$workQuery = $buildingId === null ? '' : '?building_id=' . $buildingId;
$priorityLinks = $role === 'admin'
    ? [['/admin/sepay?status=review', 'Kiểm tra giao dịch SePay'], ['/' . $role . '/remittances' . $workQuery, 'Đối soát tiền quản lý nộp']]
    : [['/manager/meters' . $workQuery, 'Chốt điện nước'], ['/manager/invoices' . $workQuery, 'Lập hóa đơn']];
?>
<div class="dashboard-stack">
    <section class="panel" aria-labelledby="staff-actions-title">
        <h2 id="staff-actions-title">Việc cần làm</h2>
        <div class="dashboard-task-list">
            <?php foreach ($priorityLinks as [$path, $label]): ?>
                <a class="dashboard-task-link" href="<?= $escape(Config::url($path)) ?>">
                    <?= $escape($label) ?><span aria-hidden="true">→</span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="panel dashboard-snapshot" aria-labelledby="dashboard-overview-title">
        <div class="dashboard-heading">
            <h2 id="dashboard-overview-title">Tổng quan vận hành</h2>
            <a href="<?= $escape(Config::url('/manager/reports' . $workQuery)) ?>">Báo cáo theo kỳ</a>
        </div>
        <form class="filter-form" method="get">
            <label>Tòa nhà
                <select name="building_id">
                    <option value="">Tất cả tòa nhà trong phạm vi</option>
                    <?php foreach ($buildings as $building): ?>
                        <option value="<?= (int) $building['id'] ?>"<?= $buildingId === (int) $building['id'] ? ' selected' : '' ?>><?= $escape($building['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="secondary-button" type="submit">Xem số liệu</button>
        </form>
        <dl class="dashboard-kpis">
            <div>
                <dt>Phòng đang thuê</dt>
                <dd>
                    <strong><?= (int) $totals['occupied_count'] ?>/<?= (int) $totals['room_count'] ?></strong>
                    <progress class="occupancy-progress" value="<?= $escape((string) $occupancyRate) ?>" max="100" aria-label="Tỷ lệ lấp đầy"></progress>
                    <small><?= $escape((string) $occupancyRate) ?>% lấp đầy · <?= (int) $totals['available_count'] ?> phòng trống</small>
                </dd>
            </div>
            <div>
                <dt>Tiền phát sinh</dt>
                <dd><strong><?= $escape(Invoice::formatVnd($totals['total_billed'])) ?></strong><small>Hóa đơn mọi kỳ</small></dd>
            </div>
            <div>
                <dt>Đã thu từ khách</dt>
                <dd><strong><?= $escape(Invoice::formatVnd($totals['total_collected'])) ?></strong><small>Theo phiếu thu</small></dd>
            </div>
            <div>
                <dt>Công nợ còn phải thu</dt>
                <dd><strong><?= $escape(Invoice::formatVnd($totals['outstanding_debt'])) ?></strong><small><?= (int) $totals['overdue_count'] ?> hóa đơn quá hạn</small></dd>
            </div>
        </dl>
    </section>

    <section class="panel">
        <div class="dashboard-heading">
            <h2>Tiền quản lý nộp chủ trọ</h2>
            <div class="workspace-actions">
                <?php if ($role === 'admin'): ?>
                    <a href="<?= $escape($remittanceUrl . '#tai-khoan-chu-tro') ?>">Tài khoản chủ trọ</a>
                <?php endif; ?>
                <a href="<?= $escape($remittanceUrl) ?>">Mở sổ đối soát</a>
            </div>
        </div>
        <dl class="dashboard-stats">
            <div class="panel"><dt>Quản lý đã thu</dt><dd><strong><?= $escape(Invoice::formatVnd($remittanceTotals['total_collected'] ?? null)) ?></strong></dd></div>
            <div class="panel"><dt>Chờ xác nhận</dt><dd><strong><?= $escape(Invoice::formatVnd($remittanceTotals['total_pending'] ?? null)) ?></strong></dd></div>
            <div class="panel"><dt>Chủ trọ đã xác nhận</dt><dd><strong><?= $escape(Invoice::formatVnd($remittanceTotals['total_confirmed'] ?? null)) ?></strong></dd></div>
            <div class="panel dashboard-highlight"><dt>Còn cần chuyển</dt><dd><strong><?= $escape(Invoice::formatVnd($remittanceTotals['total_available'] ?? null)) ?></strong></dd></div>
        </dl>
        <?php if ($ownerReceipts !== null): ?>
            <p>Chủ trọ thu trực tiếp <?= $escape(Invoice::formatVnd($ownerReceipts['direct'])) ?> · Phiếu thu chưa phân loại bên giữ <?= $escape(Invoice::formatVnd($ownerReceipts['unclassified'])) ?></p>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="dashboard-heading">
            <h2>Tình hình theo tòa nhà</h2>
            <a href="<?= $escape(Config::url($role === 'admin' ? '/admin/buildings' : '/manager/buildings')) ?>">Danh sách tòa nhà</a>
        </div>
        <?php if (!$report['buildings']): ?>
            <p>Chưa có tòa nhà trong phạm vi tài khoản.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead><tr><th>Tòa nhà</th><th>Đang thuê</th><th>Phòng trống</th><th>Đã thu</th><th>Công nợ</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($report['buildings'] as $building): ?>
                            <tr>
                                <th scope="row"><?= $escape($building['name']) ?></th>
                                <td><?= (int) $building['occupied_count'] ?>/<?= (int) $building['room_count'] ?></td>
                                <td><?= (int) $building['available_count'] ?></td>
                                <td><?= $escape(Invoice::formatVnd($building['total_collected'])) ?></td>
                                <td><?= $escape(Invoice::formatVnd($building['outstanding_debt'])) ?></td>
                                <td><a href="<?= $escape(Config::url('/manager/rooms?building_id=' . (int) $building['id'])) ?>">Sơ đồ phòng</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="dashboard-heading">
            <h2>Hóa đơn phát hành gần đây</h2>
            <a href="<?= $escape(Config::url('/manager/invoices?period=all' . ($buildingId === null ? '' : '&building_id=' . $buildingId))) ?>">Mở hóa đơn</a>
        </div>
        <?php if (!$recentInvoices): ?>
            <p>Chưa phát hành hóa đơn trong phạm vi này.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead><tr><th>Mã hóa đơn</th><th>Phòng</th><th>Kỳ</th><th>Tổng tiền</th><th>Đã thu</th><th>Trạng thái</th></tr></thead>
                    <tbody>
                        <?php foreach ($recentInvoices as $invoice): $status = strtoupper((string) $invoice['status']); ?>
                            <tr>
                                <th scope="row"><a href="<?= $escape(Config::url('/manager/invoices/show?id=' . (int) $invoice['id'])) ?>"><?= $escape((string) $invoice['invoice_code']) ?></a></th>
                                <td><?= $escape($invoice['building_name']) ?> · <?= $escape($invoice['room_code']) ?></td>
                                <td><?= (int) $invoice['billing_month'] ?>/<?= (int) $invoice['billing_year'] ?></td>
                                <td><?= $escape(Invoice::formatVnd($invoice['total_amount'])) ?></td>
                                <td><?= $escape(Invoice::formatVnd($invoice['paid_amount'])) ?></td>
                                <td><?= $escape(Invoice::STATUSES[$status] ?? $status) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
