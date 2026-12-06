<?php

namespace App\Middlewares;

use App\Controllers\Admin\UserController;
use App\Core\Config;
use App\Model\User;

require_once __DIR__ . '/../Controllers/Admin/UserController.php';

class AuthMiddleware
{
    public static function currentUser(): ?User
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['logged_in'])) {
            return null;
        }

        $id = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $user = $id === false ? null : (new UserController())->findById($id);

        if ($user === null || !$user->getIsActive() || self::dashboardUrl($user->getRole()) === null) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash_error'] = 'Phiên đăng nhập không còn hiệu lực. Vui lòng đăng nhập lại.';
            return null;
        }

        $_SESSION['username'] = $user->getUsername();
        $_SESSION['role'] = strtolower($user->getRole());
        $_SESSION['email'] = $user->getEmail();

        return $user;
    }

    public static function requireRole(string|array $allowedRoles): User
    {
        $user = self::currentUser();
        if ($user === null) {
            $_SESSION['flash_error'] ??= 'Vui lòng đăng nhập để truy cập trang này!';
            header('Location: ' . Config::url('/app/Views/auth/login.php'));
            exit;
        }

        $roles = array_map('strtolower', (array) $allowedRoles);
        if (!in_array(strtolower($user->getRole()), $roles, true)) {
            header('Location: ' . Config::url('/app/Views/unauthorized.php'));
            exit;
        }

        return $user;
    }

    public static function dashboardUrl(string $role): ?string
    {
        $path = match (strtolower($role)) {
            'admin' => '/app/Views/admin/dashboard/index.php',
            'manager' => '/app/Views/manager/dashboard/index.php',
            'tenant' => '/app/Views/tenant/dashboard/index.php',
            default => null,
        };

        return $path === null ? null : Config::url($path);
    }

    public static function requireGuest(): void
    {
        $user = self::currentUser();
        if ($user !== null) {
            header('Location: ' . self::dashboardUrl($user->getRole()));
            exit;
        }
    }
}
