<?php

use App\Core\Config;

require_once __DIR__ . '/../app/Core/Config.php';

ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');

session_set_cookie_params([
    'path' => Config::basePath() ?: '/',
    'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off'
        || parse_url(Config::get('APP_URL'), PHP_URL_SCHEME) === 'https',
    'httponly' => true,
    'samesite' => 'Lax',
]);
