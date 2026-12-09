<?php

use App\Core\Config;

require_once __DIR__ . '/../app/Core/Config.php';

try {
    require __DIR__ . '/../config/bootstrap.php';

    $basePath = Config::basePath();
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($requestPath) || (
        $basePath !== '' && $requestPath !== $basePath && !str_starts_with($requestPath, $basePath . '/')
    )) {
        http_response_code(404);
        echo 'Không tìm thấy trang.';
        return;
    }

    $routePath = substr($requestPath, strlen($basePath)) ?: '/';
    if ($routePath === '/public' || str_starts_with($routePath, '/public/')) {
        $routePath = substr($routePath, strlen('/public')) ?: '/';
    }

    // Zalo nhận tham số của nút mở hóa đơn trong phần đường dẫn.
    if (preg_match('~^/invoice/([a-f0-9]{48})$~D', $routePath, $tokenMatch)) {
        $_GET['token'] = $tokenMatch[1];
        $routePath = '/invoice';
    }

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

    [$methods, $handler] = $route;
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $methods, true)) {
        http_response_code(405);
        header('Allow: ' . implode(', ', $methods));
        echo 'Phương thức không được hỗ trợ.';
        return;
    }

    if (is_string($handler)) {
        require __DIR__ . '/..' . $handler;
    } else {
        $handler();
    }
} catch (Throwable $error) {
    error_log('Rentifia: ' . $error->getMessage());
    http_response_code(500);
    echo 'Rentifia chưa thể xử lý yêu cầu. Vui lòng thử lại sau.';
}
