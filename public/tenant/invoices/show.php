<?php

use App\Controllers\Tenant\PortalController;

$root = dirname(__DIR__, 3);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once $root . '/app/Controllers/Tenant/PortalController.php';
PortalController::invoiceShow();
