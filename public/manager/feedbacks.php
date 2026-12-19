<?php

use App\Controllers\Manager\OperationsController;

$root = dirname(__DIR__, 2);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once $root . '/app/Controllers/Manager/OperationsController.php';
OperationsController::feedbacks();
