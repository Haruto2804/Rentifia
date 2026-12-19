<?php

use App\Controllers\Manager\OperationsController;

$root = dirname(__DIR__, 3);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['POST']);

require_once $root . '/app/Controllers/Manager/OperationsController.php';
OperationsController::recordPayment();
