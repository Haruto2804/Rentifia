<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['POST']);

require_once __DIR__ . '/../../../Controllers/RoomController.php';

RoomController::changeStatus($_POST);
