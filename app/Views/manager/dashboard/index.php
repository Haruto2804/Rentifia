<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/DashboardController.php';

$data = DashboardController::manager($_GET);
if ($data === null) {
    return;
}
extract($data, EXTR_SKIP);

require __DIR__ . '/../../layouts/header.php';
require __DIR__ . '/../../dashboard/staff.php';
require __DIR__ . '/../../layouts/footer.php';
