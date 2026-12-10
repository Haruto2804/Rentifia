<?php

use App\Controllers\Auth\AuthController;
use App\Middlewares\AuthMiddleware;

require_once __DIR__ . '/../../Controllers/Auth/AuthController.php';
require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (($_GET['action'] ?? '') === 'logout') {
    AuthController::logout();
}

AuthMiddleware::requireGuest();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    (new AuthController())->login();
}

require __DIR__ . '/../index.php';
