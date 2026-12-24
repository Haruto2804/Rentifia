<?php

// Liệt kê các tòa nhà tài khoản quản lý hiện tại được phép thao tác.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\BuildingController;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Domain/BuildingController.php';

final class BuildingAccessController
{
    public static function index(): ?array
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $buildingId = isset($_GET['id'])
            ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : null;

        if ($buildingId === false) {
            http_response_code(400);
            echo 'Mã tòa nhà không hợp lệ.';
            return null;
        }

        $role = strtolower($user->getRole());
        $db = Database::getConnection();
        $buildings = BuildingController::inventory($db, $user, $buildingId);
        $floors = $buildingId !== null && $buildings ? BuildingController::floors($db, $buildingId) : [];

        $title = $role === 'manager' ? 'Tòa nhà được giao' : 'Danh sách tòa nhà';
        if ($buildingId !== null && !$buildings) {
            http_response_code(404);
        }

        $dashboardUrl = AuthMiddleware::dashboardUrl($role);
        $buildingsUrl = Config::url('/manager/buildings/index.php');
        return compact(
            'buildingId', 'buildings', 'floors', 'title', 'dashboardUrl',
            'buildingsUrl',
        );
    }
}
