<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['GET', 'HEAD']);

require_once __DIR__ . '/../../../Controllers/ResidenceController.php';

ResidenceController::exportR2($_GET);
