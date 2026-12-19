<?php

use App\Controllers\Manager\BuildingAccessController;

$root = dirname(__DIR__, 3);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once $root . '/app/Controllers/Manager/BuildingAccessController.php';
BuildingAccessController::index();
