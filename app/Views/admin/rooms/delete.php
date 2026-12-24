<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/RoomController.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = RoomController::deleteRoom($_GET, $_POST);
} else {
    $data = RoomController::confirmDelete($_GET);
}
if ($data === null) {
    return;
}
extract($data, EXTR_SKIP);

require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/confirm_delete.php';
require __DIR__ . '/../../layouts/footer.php';
