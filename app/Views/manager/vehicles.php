<?php

require_once __DIR__ . '/../../../config/bootstrap.php';
requireHttpMethod(['POST']);

require_once __DIR__ . '/../../Controllers/ResidenceController.php';

ResidenceController::manageVehicles($_POST);
