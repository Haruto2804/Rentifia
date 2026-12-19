<?php

$root = dirname(__DIR__, 2);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require $root . '/app/Views/auth/register_sucessful.php';
