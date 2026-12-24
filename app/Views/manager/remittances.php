<?php

use App\Controllers\RemittanceController;

require_once __DIR__ . '/../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once __DIR__ . '/../../Controllers/RemittanceController.php';
$data = RemittanceController::manager();
if ($data === null) {
    return;
}
extract($data, EXTR_SKIP);

require __DIR__ . '/../layouts/header.php';
require __DIR__ . '/../remittances/index.php';
require __DIR__ . '/../layouts/footer.php';
