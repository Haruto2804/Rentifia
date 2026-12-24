<?php

use App\Controllers\Manager\ServiceResidenceController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['POST']);

require_once __DIR__ . '/../../../Controllers/Manager/ServiceResidenceController.php';
ServiceResidenceController::contractServices();
