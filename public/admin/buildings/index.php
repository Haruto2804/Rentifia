<?php

use App\Controllers\Admin\BuildingController;

$root = dirname(__DIR__, 3);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once $root . '/app/Controllers/Admin/BuildingController.php';
BuildingController::index();
