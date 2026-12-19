<?php

use App\Controllers\Admin\StaffAccountController;

$root = dirname(__DIR__, 3);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once $root . '/app/Controllers/Admin/StaffAccountController.php';
StaffAccountController::index();
