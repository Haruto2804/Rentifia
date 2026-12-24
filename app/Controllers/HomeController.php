<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Config.php';

final class HomeController
{
    public static function index(): array
    {
        $user = AuthMiddleware::currentUser();
        $isLoggedIn = $user !== null;
        $currentUsername = $user?->getUsername() ?? '';
        $currentRole = strtolower($user?->getRole() ?? 'guest');
        $dashboardUrl = AuthMiddleware::dashboardUrl($currentRole) ?? Config::url('/auth/login.php');
        $internal = in_array(Config::get('APP_ENV'), ['local', 'test'], true);
        return compact('isLoggedIn', 'currentUsername', 'currentRole', 'dashboardUrl', 'internal');
    }

    public static function unauthorized(): array
    {
        $data = self::index();
        http_response_code($data['isLoggedIn'] ? 403 : 401);
        return $data;
    }
}
