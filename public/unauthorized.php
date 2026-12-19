<?php

$root = dirname(__DIR__);
require_once $root . '/config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require $root . '/app/Views/unauthorized.php';
