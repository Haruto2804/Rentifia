<?php

// Mở hồ sơ liên kết với tài khoản hiện tại và cho phép cập nhật thông tin liên hệ.

namespace App\Controllers\Tenant;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\TenantController;
use DomainException;
use PDOException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/TenantController.php';

final class ProfileController
{
    // Tìm hồ sơ theo ID tài khoản thay vì nhận ID hồ sơ từ biểu mẫu.
    public static function show(): ?array
    {
        $user = AuthMiddleware::requireRole('tenant');
        $db = Database::getConnection();
        $userId = (int) $user->getId();
        $profile = TenantController::forAccount($db, $userId);
        $values = ['phone' => $profile['phone'] ?? '', 'email' => $profile['email'] ?? ''];
        $errors = [];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực. Mở lại trang để tiếp tục.';
                return null;
            }
            if ($profile === null) {
                http_response_code(404);
                echo 'Chưa có hồ sơ liên kết với tài khoản.';
                return null;
            }

            $values = ['phone' => Form::text($_POST, 'phone'), 'email' => Form::text($_POST, 'email')];
            $phone = TenantController::normalizePhone($values['phone']);
            $errors = TenantController::contactErrors($phone, $values['email']);
            if (!$errors) {
                try {
                    TenantController::saveContact($db, $userId, [
                        'phone' => $phone === '' ? null : $phone,
                        'email' => $values['email'] === '' ? null : $values['email'],
                    ]);
                    $_SESSION['contact_notice'] = 'Đã cập nhật thông tin liên hệ.';
                    header('Location: ' . Config::url('/tenant/profile.php'), true, 303);
                    return null;
                } catch (DomainException $failure) {
                    $errors['details'] = $failure->getMessage();
                } catch (PDOException $failure) {
                    if ((int) ($failure->errorInfo[1] ?? 0) !== 1062) {
                        throw $failure;
                    }
                    $errors['phone'] = 'Số điện thoại đã có trong một hồ sơ khác.';
                }
            }
            http_response_code(422);
        }

        $notice = $_SESSION['contact_notice'] ?? '';
        unset($_SESSION['contact_notice']);
        $title = 'Hồ sơ của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl('tenant');
        return compact(
            'profile', 'values', 'errors', 'notice', 'title',
            'dashboardUrl',
        );
    }
}
