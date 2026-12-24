<?php

require_once __DIR__ . '/../../../config/bootstrap.php';
requireHttpMethod(['GET', 'POST']);

// Điểm vào đăng xuất từ các đường dẫn cũ. Toàn bộ việc hủy phiên do AuthController xử lý.

require_once __DIR__ . '/../../Controllers/AuthController.php';

AuthController::logout();
