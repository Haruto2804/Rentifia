<?php

use App\Controllers\Manager\MeterController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/Manager/MeterController.php';
MeterController::image();
