<?php

// Thiết lập cấu hình PHP và phạm vi cookie trước khi định tuyến mỗi yêu cầu.

use App\Core\Config;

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
