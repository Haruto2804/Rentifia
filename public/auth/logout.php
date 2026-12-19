<?php

$root = dirname(__DIR__, 2);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'POST']);

require $root . '/app/Views/auth/logout.php';
