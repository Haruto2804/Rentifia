<?php

// Quản lý lưu tài khoản của mình để đối chiếu các hóa đơn sử dụng luồng thu cũ.

namespace App\Controllers\Manager;

use App\Core\Config;
use App\Core\Database;
use App\Core\Form;
use App\Middlewares\AuthMiddleware;
use App\Controllers\Domain\ManagerBankAccountController;
use DomainException;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../../Core/Form.php';
require_once __DIR__ . '/../Domain/ManagerBankAccountController.php';

final class BankAccountController
{
    // Kiểm tra vai trò và mã chống giả mạo trước khi lưu. GET hiển thị dữ liệu hiện có.
    public static function show(): ?array
    {
        $manager = AuthMiddleware::requireRole('manager');
        $db = Database::getConnection();
        $account = ManagerBankAccountController::current($db, (int) $manager->getId());
        $values = $account ?? ['bank_id' => '', 'bank_account_no' => '', 'bank_account_name' => ''];
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Form::hasValidToken()) {
                http_response_code(403);
                echo 'Phiên biểu mẫu đã hết hiệu lực.';
                return null;
            }
            $values = [
                'bank_id' => Form::text($_POST, 'bank_id'),
                'bank_account_no' => Form::text($_POST, 'bank_account_no'),
                'bank_account_name' => mb_strtoupper(Form::text($_POST, 'bank_account_name'), 'UTF-8'),
            ];
            try {
                ManagerBankAccountController::save($db, $manager, $values);
                $_SESSION['bank_account_notice'] = 'Đã lưu tài khoản nhận tiền.';
                header('Location: ' . Config::url('/manager/bank-account.php'), true, 303);
                return null;
            } catch (DomainException $e) {
                $error = $e->getMessage();
                http_response_code(422);
            }
        }

        $notice = $_SESSION['bank_account_notice'] ?? '';
        unset($_SESSION['bank_account_notice']);
        $title = 'Tài khoản nhận tiền của tôi';
        $dashboardUrl = AuthMiddleware::dashboardUrl('manager');
        return compact(
            'account', 'values', 'error', 'notice', 'title',
            'dashboardUrl',
        );
    }
}
