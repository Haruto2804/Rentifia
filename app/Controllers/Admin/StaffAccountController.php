<?php

// Admin cấp tài khoản làm việc cho chủ trọ và quản lý tòa nhà.

namespace App\Controllers\Admin;

use App\Core\Config;
use App\Middlewares\AuthMiddleware;
use App\Model\User;

require_once __DIR__ . '/../../Middlewares/AuthMiddleware.php';

final class StaffAccountController
{
    // Đọc biểu mẫu, kiểm tra quyền, dữ liệu trùng và băm mật khẩu trước khi tạo tài khoản.
    public static function index(): void
    {
        $admin = AuthMiddleware::requireRole('admin');
        $staffUrl = Config::url('/admin/users/index.php');
        $token = $_SESSION['staff_account_csrf'] ??= bin2hex(random_bytes(32));
        $notice = $_SESSION['staff_account_notice'] ?? '';
        unset($_SESSION['staff_account_notice']);
        $errors = [];
        $values = ['username' => '', 'email' => '', 'role' => 'manager'];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $submittedToken = self::field('csrf_token');
            if (!hash_equals($token, $submittedToken)) {
                http_response_code(403);
                $errors[] = 'Phiên biểu mẫu đã hết hiệu lực. Vui lòng gửi lại.';
            } else {
                $values = [
                    'username' => strtolower(trim(self::field('username'))),
                    'email' => strtolower(trim(self::field('email'))),
                    'role' => self::field('role'),
                ];
                $password = self::field('password');
                $errors = self::validate($values, $password);

                if (!$errors) {
                    $accounts = new UserController();
                    if (self::alreadyExists($accounts, $values)) {
                        $errors[] = 'Tên đăng nhập hoặc email đã được sử dụng.';
                    } else {
                        $user = new User(
                            username: $values['username'],
                            password_hash: password_hash($password, PASSWORD_DEFAULT),
                            email: $values['email'],
                            role: $values['role']
                        );
                        if ($accounts->addUser($user)) {
                            unset($_SESSION['staff_account_csrf']);
                            $_SESSION['staff_account_notice'] = 'Đã cấp tài khoản ' . $values['username'] . '.';
                            header('Location: ' . $staffUrl, true, 303);
                            return;
                        }

                        if (self::alreadyExists($accounts, $values)) {
                            $errors[] = 'Tên đăng nhập hoặc email đã được sử dụng.';
                        } else {
                            http_response_code(500);
                            $errors[] = 'Chưa thể lưu tài khoản. Vui lòng thử lại.';
                        }
                    }
                }

                if (http_response_code() !== 500) {
                    http_response_code(422);
                }
            }
        }

        $title = 'Cấp tài khoản nhân sự';
        $dashboardUrl = AuthMiddleware::dashboardUrl($admin->getRole());
        $pageView = __DIR__ . '/../../Views/admin/users/create_staff.php';
        require __DIR__ . '/../../Views/layouts/workspace.php';
    }

    // Chỉ nhận chuỗi từ POST để một trường bị gửi thành mảng không lọt vào kiểm tra đăng ký.
    private static function field(string $key): string
    {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    // Áp cùng quy tắc tên đăng nhập, email, vai trò và mật khẩu khi cấp tài khoản.
    private static function validate(array $values, string $password): array
    {
        $errors = [];
        if (!preg_match('/^[a-z0-9_]{3,20}$/D', $values['username'])) {
            $errors[] = 'Tên đăng nhập dài 3–20 ký tự và chỉ gồm chữ cái, số hoặc dấu gạch dưới.';
        }
        if (strlen($values['email']) > 100 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Nhập địa chỉ email hợp lệ, tối đa 100 ký tự.';
        }
        if (!in_array($values['role'], ['admin', 'manager'], true)) {
            $errors[] = 'Chọn vai trò Admin hoặc Manager.';
        }
        if (strlen($password) < 8 || strlen($password) > 72 || $password !== trim($password)
            || str_contains($password, "\0") || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors[] = 'Mật khẩu dài 8–72 byte, có cả chữ và số. Bỏ khoảng trắng ở hai đầu.';
        }
        return $errors;
    }

    // Kiểm tra cả tên đăng nhập lẫn email vì chúng là hai trường định danh duy nhất.
    private static function alreadyExists(UserController $accounts, array $values): bool
    {
        return $accounts->findByUsername($values['username']) !== null
            || $accounts->findByEmail($values['email']) !== null;
    }
}
