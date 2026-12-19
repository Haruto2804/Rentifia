<?php

use App\Controllers\Guest\PublicInvoiceController;

$root = dirname(__DIR__);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once $root . '/app/Controllers/Guest/PublicInvoiceController.php';
PublicInvoiceController::show();
