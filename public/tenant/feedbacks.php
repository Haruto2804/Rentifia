<?php

use App\Controllers\Tenant\PortalController;

$root = dirname(__DIR__, 2);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD', 'POST']);

require_once $root . '/app/Controllers/Tenant/PortalController.php';
PortalController::feedbacks();
