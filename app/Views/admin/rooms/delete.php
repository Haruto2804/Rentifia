<?php

use App\Controllers\Manager\RoomController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../../Controllers/Manager/RoomController.php';
$data = RoomController::delete();
if ($data === null) {
    return;
}
extract($data, EXTR_SKIP);

require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../layouts/confirm_delete.php';
require __DIR__ . '/../../layouts/footer.php';
