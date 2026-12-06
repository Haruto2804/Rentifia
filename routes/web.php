<?php

$home = '/app/Views/index.php';
$views = [
    $home => ['GET', 'HEAD'],
    '/app/Views/auth/login.php' => ['GET', 'HEAD', 'POST'],
    '/app/Views/auth/register.php' => ['GET', 'HEAD', 'POST'],
    '/app/Views/auth/verify_otp.php' => ['GET', 'HEAD', 'POST'],
    '/app/Views/auth/register_sucessful.php' => ['GET', 'HEAD'],
    '/app/Views/auth/logout.php' => ['GET', 'POST'],
    '/app/Views/admin/dashboard/index.php' => ['GET', 'HEAD'],
    '/app/Views/manager/dashboard/index.php' => ['GET', 'HEAD'],
    '/app/Views/tenant/dashboard/index.php' => ['GET', 'HEAD'],
    '/app/Views/unauthorized.php' => ['GET', 'HEAD'],
];

$routes = [
    '/' => [$views[$home], $home],
    '/index.php' => [$views[$home], $home],
    '/app/Views/index.html' => [$views[$home], $home],
];
foreach ($views as $uri => $methods) {
    $routes[$uri] = [$methods, $uri];
}

return $routes;
