<?php

require_once __DIR__ . '/../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../Controllers/RemittanceController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = RemittanceController::submitTransfer($_GET, $_POST);
} else {
    $data = RemittanceController::manager($_GET);
}
if ($data === null) {
    return;
}
$paymentMethods = $data['paymentMethods'];
$hasOwnerBankAccount = $data['hasOwnerBankAccount'];
$isOwner = $data['isOwner'];
$url = $data['url'];
$buildingId = $data['buildingId'];
$byBuilding = $data['byBuilding'];
$query = $data['query'];
$page = $data['page'];
$today = $data['today'];
$values = $data['values'];
$error = $data['error'];
$balances = $data['balances'];
$selected = $data['selected'];
$ownerBankBuildings = $data['ownerBankBuildings'];
$transfers = $data['transfers'];
$receipts = $data['receipts'];
$notice = $data['notice'];
$title = $data['title'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../layouts/header.php';
require __DIR__ . '/../remittances/index.php';
require __DIR__ . '/../layouts/footer.php';
