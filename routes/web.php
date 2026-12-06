<?php

use App\Controllers\Admin\BuildingController;
use App\Controllers\Admin\StaffAccountController;
use App\Controllers\Manager\BuildingAccessController;
use App\Controllers\Manager\RoomController;
use App\Controllers\Tenant\ProfileController;

require_once __DIR__ . '/../app/Controllers/Admin/BuildingController.php';
require_once __DIR__ . '/../app/Controllers/Admin/StaffAccountController.php';
require_once __DIR__ . '/../app/Controllers/Manager/BuildingAccessController.php';
require_once __DIR__ . '/../app/Controllers/Manager/RoomController.php';
require_once __DIR__ . '/../app/Controllers/Tenant/ProfileController.php';

$home = '/app/Views/index.php';
$views = [
    $home => ['GET', 'HEAD'],
    '/app/Views/auth/login.php' => ['GET', 'HEAD', 'POST'],
    '/app/Views/auth/register.php' => ['GET', 'HEAD', 'POST'],
    '/app/Views/auth/verify_otp.php' => ['GET', 'HEAD', 'POST'],
    '/app/Views/auth/register_sucessful.php' => ['GET', 'HEAD'],
    '/app/Views/auth/logout.php' => ['GET', 'POST'],
    '/app/Views/admin/dashboard/index.php' => ['GET', 'HEAD'],
    '/app/Views/manager/dashboard/index.php' => ['GET', 'HEAD'],
    '/app/Views/tenant/dashboard/index.php' => ['GET', 'HEAD'],
    '/app/Views/unauthorized.php' => ['GET', 'HEAD'],
];

$routes = [
    '/' => [$views[$home], $home],
    '/index.php' => [$views[$home], $home],
    '/app/Views/index.html' => [$views[$home], $home],
];
foreach ($views as $uri => $methods) {
    $routes[$uri] = [$methods, $uri];
}

$routes['/manager/buildings'] = [['GET', 'HEAD'], [BuildingAccessController::class, 'index']];
$routes['/tenant/profile'] = [['GET', 'HEAD'], [ProfileController::class, 'show']];

$routes['/admin/users'] = [['GET', 'HEAD', 'POST'], [StaffAccountController::class, 'index']];

$routes['/admin/buildings'] = [['GET', 'HEAD'], [BuildingController::class, 'index']];
$routes['/admin/buildings/edit'] = [['GET', 'HEAD', 'POST'], [BuildingController::class, 'edit']];

$routes['/manager/rooms'] = [['GET', 'HEAD'], [RoomController::class, 'index']];
$routes['/app/Views/manager/rooms/index.php'] = $routes['/manager/rooms'];
$routes['/manager/rooms/edit'] = [['GET', 'HEAD', 'POST'], [RoomController::class, 'edit']];

return $routes;
