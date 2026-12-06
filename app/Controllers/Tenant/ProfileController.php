<?php

namespace App\Controllers\Tenant;

use App\Core\Database;
use App\Middlewares\AuthMiddleware;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';

final class ProfileController
{
    public static function show(): void
    {
        $user = AuthMiddleware::requireRole('tenant');
        $statement = Database::getConnection()->prepare(
            'SELECT full_name, email, phone FROM tenants WHERE user_id = :user_id LIMIT 2'
        );
        $statement->execute(['user_id' => $user->getId()]);
        $profiles = $statement->fetchAll();
        $profile = count($profiles) === 1 ? $profiles[0] : null;

        $title = 'Hồ sơ của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl($user->getRole());
        $pageView = __DIR__ . '/../../Views/tenant/profile.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }
}
