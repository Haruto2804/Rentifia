<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/DashboardController.php';

$data = DashboardController::manager($_GET);
if ($data === null) {
    return;
}
$invoiceStatuses = $data['invoiceStatuses'];
$title = $data['title'];
$buildings = $data['buildings'];
$buildingId = $data['buildingId'];
$report = $data['report'];
$recentInvoices = $data['recentInvoices'];
$remittanceTotals = $data['remittanceTotals'];
$ownerReceipts = $data['ownerReceipts'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../dashboard/staff.php';
require __DIR__ . '/../../layouts/footer.php';
