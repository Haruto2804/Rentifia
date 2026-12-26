<?php

// Đọc lại tài khoản từ session và kiểm tra vai trò trước khi controller thực hiện nghiệp vụ.

require_once __DIR__ . '/../Controllers/UserController.php';

class AuthMiddleware
{
    public static function currentUser(): ?User
    {
        if (session_status() === PHP_SESSION_NONE) {
            // Đọc dữ liệu phiên dựa trên cookie của trình duyệt rồi mở quyền truy cập $_SESSION.
            session_start();
        }
        if (empty($_SESSION['logged_in'])) {
            return null;
        }

        // Session lưu ID. Đọc lại tài khoản để lấy vai trò và trạng thái khóa mới nhất.
        $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $user = $userId === false ? null : (new UserController())->findById($userId);

        if ($user === null || !$user->getIsActive() || self::dashboardUrl($user->getRole()) === null) {
            // Hủy phiên cũ nếu tài khoản đã bị xóa, bị khóa hoặc có vai trò ngoài hệ thống.
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash_error'] = 'Phiên đăng nhập không còn hiệu lực. Vui lòng đăng nhập lại.';
            return null;
        }

        // Đồng bộ dữ liệu hiển thị trong phiên với bản ghi vừa đọc từ CSDL.
        $_SESSION['username'] = $user->getUsername();
        $_SESSION['role'] = strtolower($user->getRole());
        $_SESSION['email'] = $user->getEmail();

        return $user;
    }

    public static function requireRole(string|array $allowedRoles): User
    {
        // Controller gọi hàm này trước khi đọc dữ liệu hoặc nhận thay đổi từ biểu mẫu.
        $user = self::currentUser();
        if ($user === null) {
            $_SESSION['flash_error'] ??= 'Vui lòng đăng nhập để truy cập trang này!';
            header('Location: ' . Config::url('/auth/login.php'));
            exit;
        }

        // Controller có thể truyền một vai trò hoặc một mảng. Ép về mảng để kiểm tra chung.
        $normalizedRoles = array_map('strtolower', (array) $allowedRoles);
        $userRole = strtolower($user->getRole());
        if (!in_array($userRole, $normalizedRoles, true)) {
            header('Location: ' . Config::url('/unauthorized.php'));
            exit;
        }

        return $user;
    }

    // Ánh xạ từng vai trò hợp lệ tới bảng điều hành tương ứng.
    public static function dashboardUrl(string $role): ?string
    {
        $path = match (strtolower($role)) {
            'admin' => '/admin/dashboard/index.php',
            'manager' => '/manager/dashboard/index.php',
            'tenant' => '/tenant/dashboard/index.php',
            default => null,
        };

        return $path === null ? null : Config::url($path);
    }

    // Tài khoản đã đăng nhập được điều hướng về bảng điều hành khi mở lại trang khách.
    public static function requireGuest(): void
    {
        $user = self::currentUser();
        if ($user !== null) {
            header('Location: ' . self::dashboardUrl($user->getRole()));
            exit;
        }
    }
}
