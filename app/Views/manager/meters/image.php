<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/UtilityReadingController.php';

UtilityReadingController::image($_GET);
