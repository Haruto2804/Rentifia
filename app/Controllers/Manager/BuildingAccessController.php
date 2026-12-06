<?php

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Middlewares\AuthMiddleware;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';

final class BuildingAccessController
{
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
        $filters = [];
        $params = [];
        if ($role === 'manager') {
            $filters[] = 'manager_id = :manager_id';
            $params['manager_id'] = $user->getId();
        }
        if ($buildingId !== null) {
            $filters[] = 'id = :id';
            $params['id'] = $buildingId;
        }

        $sql = 'SELECT id, name, address FROM buildings';
        if ($filters) {
            $sql .= ' WHERE ' . implode(' AND ', $filters);
        }
        $statement = Database::getConnection()->prepare($sql . ' ORDER BY name, id');
        $statement->execute($params);
        $buildings = $statement->fetchAll();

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
