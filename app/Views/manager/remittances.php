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
extract($data, EXTR_SKIP);

require __DIR__ . '/../layouts/header.php';
require __DIR__ . '/../remittances/index.php';
require __DIR__ . '/../layouts/footer.php';
