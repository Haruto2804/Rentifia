<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/BuildingController.php';

$id = $_GET['id'] ?? null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = BuildingController::deleteBuilding($id, $_POST);
} else {
    $data = BuildingController::confirmDelete($id);
}
if ($data === null) {
    return;
}
$error = $data['error'];
$cancelUrl = $data['cancelUrl'];
$title = $data['title'];
$itemName = $data['itemName'];
$description = $data['description'];
$dashboardUrl = $data['dashboardUrl'];

require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/confirm_delete.php';
require __DIR__ . '/../../layouts/footer.php';
