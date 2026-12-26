<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/UserController.php';

final class StaffAccountController
{
    // Đọc biểu mẫu, kiểm tra quyền, dữ liệu trùng và băm mật khẩu trước khi tạo tài khoản.
    public static function index(): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        return self::loadPage($admin);
    }

    public static function createStaff(array $post): ?array
    {
        $admin = AuthMiddleware::requireRole('admin');
        $data = self::loadPage($admin);
        $staffUrl = $data['staffUrl'];
        $token = $data['token'];
        $errors = $data['errors'];
        $values = $data['values'];

        $submittedToken = self::field($post, 'csrf_token');
        if (!hash_equals($token, $submittedToken)) {
            http_response_code(403);
            $errors[] = 'Phiên biểu mẫu đã hết hiệu lực. Vui lòng gửi lại.';
        } else {
            // Chuẩn hóa tên đăng nhập và email trước khi tra trùng. Mật khẩu giữ dạng người dùng nhập.
            $values = [
                'username' => strtolower(trim(self::field($post, 'username'))),
                'email' => strtolower(trim(self::field($post, 'email'))),
                'role' => self::field($post, 'role'),
            ];
            $password = self::field($post, 'password');
            $errors = self::validate($values, $password);

            if (!$errors) {
                $accounts = new UserController();
                if (self::alreadyExists($accounts, $values)) {
                    $errors[] = 'Tên đăng nhập hoặc email đã được sử dụng.';
                } else {
                    // User là đối tượng truyền dữ liệu sang UserController để lưu bảng users.
                    $user = (new User())
                        ->setUsername($values['username'])
                        ->setPasswordHash(password_hash($password, PASSWORD_DEFAULT))
                        ->setEmail($values['email'])
                        ->setRole($values['role']);
                    if ($accounts->addUser($user)) {
                        // Xóa mã form đã dùng và báo kết quả ở GET kế tiếp sau chuyển hướng 303.
                        unset($_SESSION['staff_account_csrf']);
                        $_SESSION['staff_account_notice'] = 'Đã cấp tài khoản ' . $values['username'] . '.';
                        header('Location: ' . $staffUrl, true, 303);
                        return null;
                    }

                    // Có thể một yêu cầu khác vừa tạo trùng sau lần kiểm tra đầu tiên.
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
        $data['values'] = $values;
        $data['errors'] = $errors;
        return $data;
    }

    private static function loadPage(User $admin): array
    {
        $staffUrl = Config::url('/admin/users/index.php');
        $token = $_SESSION['staff_account_csrf'] ??= bin2hex(random_bytes(32));
        $notice = $_SESSION['staff_account_notice'] ?? '';
        unset($_SESSION['staff_account_notice']);
        $errors = [];
        $values = ['username' => '', 'email' => '', 'role' => 'manager'];

        $title = 'Cấp tài khoản nhân sự';
        $dashboardUrl = AuthMiddleware::dashboardUrl($admin->getRole());
        return compact(
            'staffUrl', 'token', 'notice', 'errors', 'values',
            'title', 'dashboardUrl',
        );
    }

    // Chỉ nhận chuỗi từ POST để một trường bị gửi thành mảng không lọt vào kiểm tra đăng ký.
    private static function field(array $post, string $key): string
    {
        $value = $post[$key] ?? '';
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
