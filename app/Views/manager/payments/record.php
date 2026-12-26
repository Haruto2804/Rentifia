<?php

require_once __DIR__ . '/../../../../config/bootstrap.php';
requireHttpMethod(['POST']);

require_once __DIR__ . '/../../../Controllers/PaymentController.php';

// Form bên trang chi tiết hóa đơn gửi sang đây. Controller lập phiếu rồi chuyển hướng về hóa đơn.
PaymentController::recordPayment($_POST);
