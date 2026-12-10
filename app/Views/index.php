<?php

use App\Core\Config;
use App\Middlewares\AuthMiddleware;

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';

$user = AuthMiddleware::currentUser();
$isLoggedIn = $user !== null;
$currentUsername = $user?->getUsername() ?? '';
$currentRole = strtolower($user?->getRole() ?? 'guest');
$dashboardUrl = AuthMiddleware::dashboardUrl($currentRole) ?? Config::url('/app/Views/auth/login.php');

require __DIR__ . '/home/internal.php';
