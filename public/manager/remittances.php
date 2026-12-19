<?php

use App\Controllers\RemittanceController;

$root = dirname(__DIR__, 2);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once $root . '/app/Controllers/RemittanceController.php';
RemittanceController::manager();
