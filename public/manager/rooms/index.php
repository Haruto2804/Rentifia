<?php

use App\Controllers\Manager\RoomController;

$root = dirname(__DIR__, 3);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once $root . '/app/Controllers/Manager/RoomController.php';
RoomController::index();
