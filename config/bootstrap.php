<?php

// Thiết lập cấu hình PHP và phạm vi cookie trước khi định tuyến mỗi yêu cầu.

require_once __DIR__ . '/../app/Core/format.php';
require_once __DIR__ . '/../app/Core/Config.php';

// Đưa lỗi vào nhật ký máy chủ và chỉ chấp nhận ID phiên đã được máy chủ cấp.
ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');

// Phạm vi cookie theo thư mục ứng dụng. Bật Secure khi truy cập bằng HTTPS.
session_set_cookie_params([
    'path' => Config::basePath() ?: '/',
    'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off'
        || parse_url(Config::get('APP_URL'), PHP_URL_SCHEME) === 'https',
    'httponly' => true,
    'samesite' => 'Lax',
]);

// Trang đăng nhập và trang chủ dùng đường dẫn này để tải ảnh, CSS và liên kết.
$basePath = Config::basePath() . '/app/Views';

function url(string $path = '/'): string
{
    return Config::url($path);
}

set_exception_handler(function (Throwable $error): void {
    error_log('Rentifia: ' . $error->getMessage());
    http_response_code(500);
    echo 'Rentifia chưa thể xử lý yêu cầu. Vui lòng thử lại sau.';
});

// Mỗi View khai báo cách trình duyệt được phép gọi tệp đó.
function requireHttpMethod(array $allowedMethods): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $allowedMethods, true)) {
        http_response_code(405);
        header('Allow: ' . implode(', ', $allowedMethods));
        echo 'Phương thức không được hỗ trợ.';
        exit;
    }
}
