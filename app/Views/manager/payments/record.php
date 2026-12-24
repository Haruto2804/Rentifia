<?php

use App\Controllers\Manager\OperationsController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['POST']);

require_once __DIR__ . '/../../../Controllers/Manager/OperationsController.php';
OperationsController::recordPayment();
