<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['POST']);

require_once __DIR__ . '/../../../Controllers/PaymentController.php';

PaymentController::recordPayment($_POST);
