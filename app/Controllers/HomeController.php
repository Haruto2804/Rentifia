<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Config.php';

final class HomeController
{
    public static function index(): array
    {
        // currentUser() trả null nếu trang chủ đang được mở như khách chưa đăng nhập.
        $user = AuthMiddleware::currentUser();
        $isLoggedIn = $user !== null;
        $currentUsername = $user?->getUsername() ?? '';
        $currentRole = strtolower($user?->getRole() ?? 'guest');
        // Khách chưa có bảng điều khiển nên nút dẫn sang trang đăng nhập.
        $dashboardUrl = AuthMiddleware::dashboardUrl($currentRole) ?? Config::url('/auth/login.php');
        // Màn nội bộ dùng cho cấu hình local hoặc test. View dùng cờ này để chọn giao diện.
        $internal = in_array(Config::get('APP_ENV'), ['local', 'test'], true);
        return compact('isLoggedIn', 'currentUsername', 'currentRole', 'dashboardUrl', 'internal');
    }

    public static function unauthorized(): array
    {
        $data = self::index();
        // 403 là đã đăng nhập nhưng thiếu quyền. 401 là chưa xác thực phiên đăng nhập.
        http_response_code($data['isLoggedIn'] ? 403 : 401);
        return $data;
    }
}
