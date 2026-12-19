<?php

use App\Controllers\Manager\ServiceResidenceController;

$root = dirname(__DIR__, 3);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once $root . '/app/Controllers/Manager/ServiceResidenceController.php';
ServiceResidenceController::services();
