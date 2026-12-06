<?php

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Middlewares\AuthMiddleware;
use App\Model\Building;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Models/Building.php';

final class BuildingAccessController
{
    public static function dashboard(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $buildings = Building::inventory(Database::getConnection(), $user);
        $roomCount = array_sum(array_column($buildings, 'room_count'));
        $availableRooms = array_sum(array_column($buildings, 'available_count'));
        $occupiedRooms = array_sum(array_column($buildings, 'occupied_count'));
        $currentUsername = $user->getUsername();
        $currentEmail = $user->getEmail();
        $basePath = Config::basePath();

        require __DIR__ . '/../../Views/manager/dashboard/index.php';
    }

    public static function index(): void
    {
        $user = AuthMiddleware::requireRole(['manager', 'admin']);
        $buildingId = isset($_GET['id'])
            ? filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : null;

        if ($buildingId === false) {
            http_response_code(400);
            echo 'Mã tòa nhà không hợp lệ.';
            return;
        }

        $role = strtolower($user->getRole());
        $db = Database::getConnection();
        $buildings = Building::inventory($db, $user, $buildingId);
        $floors = $buildingId !== null && $buildings ? Building::floors($db, $buildingId) : [];

        $title = $role === 'manager' ? 'Tòa nhà được giao' : 'Danh sách tòa nhà';
        if ($buildingId !== null && !$buildings) {
            http_response_code(404);
        }

        $pageView = __DIR__ . '/../../Views/manager/buildings/index.php';
        $dashboardUrl = AuthMiddleware::dashboardUrl($role);
        $buildingsUrl = Config::url('/manager/buildings');
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }
}
