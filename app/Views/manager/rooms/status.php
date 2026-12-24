<?php

use App\Controllers\Manager\ContractController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['POST']);

require_once __DIR__ . '/../../../Controllers/Manager/ContractController.php';
ContractController::roomStatus();
