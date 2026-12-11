<?php

// Điểm vào ứng dụng. Bỏ thư mục cài đặt, tra route và chuyển yêu cầu sang đúng trang PHP.

use App\Core\Config;

require_once __DIR__ . '/../app/Core/Config.php';

try {
    // Mọi yêu cầu web vào đây để thống nhất cấu hình và chọn controller.
    require __DIR__ . '/../config/bootstrap.php';

    $basePath = Config::basePath();
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    // Với WAMP, địa chỉ phải bắt đầu bằng đúng thư mục ứng dụng (ví dụ /Rentifia).
    $belongsToApp = is_string($requestPath)
        && ($basePath === '' || $requestPath === $basePath || str_starts_with($requestPath, $basePath . '/'));
    if (!$belongsToApp) {
        http_response_code(404);
        echo 'Không tìm thấy trang.';
        return;
    }

    // Bỏ thư mục cài đặt trước khi tra bảng định tuyến.
    $routePath = substr($requestPath, strlen($basePath)) ?: '/';
    if ($routePath === '/public' || str_starts_with($routePath, '/public/')) {
        $routePath = substr($routePath, strlen('/public')) ?: '/';
    }

    // Zalo nhận tham số của nút mở hóa đơn trong phần đường dẫn.
    if (preg_match('~^/invoice/([a-f0-9]{48})$~D', $routePath, $tokenMatch)) {
        $_GET['token'] = $tokenMatch[1];
        $routePath = '/invoice';
    }

    // Máy chủ PHP tích hợp tự phục vụ các tệp tĩnh khớp danh sách phần mở rộng.
    if (PHP_SAPI === 'cli-server'
        && $requestPath === $routePath
        && preg_match('~^/assets/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.(?:css|js|png|jpe?g|svg|gif|webp|ico|woff2?)$~Di', $routePath)
        && is_file(__DIR__ . $routePath)) {
        return false;
    }

    $routes = require __DIR__ . '/../routes/web.php';
    $route = $routes[$routePath] ?? null;
    if ($route === null) {
        http_response_code(404);
        echo 'Không tìm thấy trang.';
        return;
    }

    // Mỗi route có phương thức HTTP được phép và nơi tiếp nhận yêu cầu.
    [$allowedMethods, $handler] = $route;
    $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($requestMethod, $allowedMethods, true)) {
        http_response_code(405);
        header('Allow: ' . implode(', ', $allowedMethods));
        echo 'Phương thức không được hỗ trợ.';
        return;
    }

    if (is_string($handler)) {
        require __DIR__ . '/..' . $handler;
    } else {
        $handler();
    }
} catch (Throwable $error) {
    // Nhật ký giữ nguyên nhân kỹ thuật. Trình duyệt nhận thông báo chung.
    error_log('Rentifia: ' . $error->getMessage());
    http_response_code(500);
    echo 'Rentifia chưa thể xử lý yêu cầu. Vui lòng thử lại sau.';
}
