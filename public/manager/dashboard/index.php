<?php

use App\Controllers\DashboardController;

$root = dirname(__DIR__, 3);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once $root . '/app/Controllers/DashboardController.php';
DashboardController::manager();
