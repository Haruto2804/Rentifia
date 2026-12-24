<?php

use App\Controllers\Manager\TenantController;

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/Manager/TenantController.php';
TenantController::document();
