<?php

require_once __DIR__ . '/../Middlewares/AuthMiddleware.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Form.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Services/MailService.php';
require_once __DIR__ . '/UserController.php';

final class AuthController
{
    private UserController $userController;
    public function __construct()
    {

        $this->userController = new UserController();
    }

    public static function loginPage(array $get): array
    {
        if (($get['action'] ?? '') === 'logout') {
            self::logout();
        }
        AuthMiddleware::requireGuest();
        $username = '';
        $errorMessage = $_SESSION['flash_error'] ?? '';
        $successMessage = $_SESSION['flash_success'] ?? '';
        unset($_SESSION['flash_error'], $_SESSION['flash_success']);
        return compact('username', 'errorMessage', 'successMessage');
    }

    public static function submitLogin(array $post): array
    {
        AuthMiddleware::requireGuest();
        if (($post['action'] ?? '') === 'login') {
            (new self())->login($post);
        }
        $data = self::loginPage([]);
        $data['username'] = Form::text($post, 'username');
        return $data;
    }

    public static function registerPage(): array
    {
        AuthMiddleware::requireGuest();
        $errorMessage = $_SESSION['flash_error'] ?? '';
        $successMessage = $_SESSION['flash_success'] ?? '';
        $oldInput = $_SESSION['old_input'] ?? [];
        unset($_SESSION['flash_error'], $_SESSION['flash_success'], $_SESSION['old_input']);
        return compact('errorMessage', 'successMessage', 'oldInput');
    }

    public static function submitRegistration(array $post): array
    {
        AuthMiddleware::requireGuest();
        if (($post['action'] ?? '') === 'register') {
            (new self())->initiateRegister($post);
        }
        return self::registerPage();
    }

    private static function requirePendingRegistration(): void
    {
        AuthMiddleware::requireGuest();
        if (empty($_SESSION['pending_register']) || empty($_SESSION['register_otp'])) {
            header('Location: ' . Config::url('/auth/register.php'));
            exit;
        }
    }

    public static function submitOtp(array $post): array
    {
        self::requirePendingRegistration();
        $action = $post['action'] ?? '';
        if ($action === 'verify_otp') {
            (new self())->verifyOtp($post);
        } elseif ($action === 'resend_otp') {
            (new self())->resendOtp($post);
        }
        return self::otpPage();
    }

    public static function otpPage(): array
    {
        self::requirePendingRegistration();
        $pendingEmail = $_SESSION['pending_register']['email'] ?? '';
        $pendingUsername = $_SESSION['pending_register']['username'] ?? '';
        $errorMessage = $_SESSION['flash_error'] ?? '';
        $infoMessage = $_SESSION['flash_info'] ?? '';
        unset($_SESSION['flash_error'], $_SESSION['flash_info']);
        return compact('pendingEmail', 'pendingUsername', 'errorMessage', 'infoMessage');
    }

    public static function registrationSuccess(array $get): array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $registeredUsername = $_SESSION['registered_username'] ?? Form::text($get, 'username');
        $successMessage = $_SESSION['flash_success'] ?? 'Tài khoản của bạn đã được khởi tạo thành công!';
        unset($_SESSION['registered_username'], $_SESSION['flash_success']);
        return compact('registeredUsername', 'successMessage');
    }

    // Tìm tài khoản rồi kiểm tra trạng thái, mật khẩu đã băm và trang đích theo vai trò.
    public function login(array $post)
    {

        // Mở phiên nếu trang chưa mở. Khi đăng nhập thành công, ID tài khoản được lưu trong phiên này.
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Tên trường trong login.php trở thành khóa của mảng POST.
        $username = Form::text($post, 'username');
        $password = Form::text($post, 'password');
        if (!$username || !$password) {
            $_SESSION['flash_error'] = "Username và Password không được để trống!!";
            header('Location: ' . Config::url('/auth/login.php'));
            exit;
        }

        try {
            $user = $this->userController->findByUsername($username);
            if (!$user) {
                $_SESSION['flash_error'] = "Tài khoản không tồn tại trong hệ thống!";
                header('Location: ' . Config::url('/auth/login.php'));
                exit;
            }

            if (!$user->getIsActive()) {
                $_SESSION['flash_error'] = "Tài khoản của bạn đang bị tạm khóa. Vui lòng liên hệ quản trị viên!";
                header('Location: ' . Config::url('/auth/login.php'));
                exit;
            }

            // So mật khẩu người dùng vừa gửi với bản băm đã lưu trong bảng users.
            $result = password_verify($password, $user->getPasswordHash());
            if (!$result) {
                $_SESSION["flash_error"] = "Mật khẩu không chính xác. Vui lòng kiểm tra lại!";
                header('Location: ' . Config::url('/auth/login.php'));
                exit;
            }

            // Đọc vai trò từ bản ghi tài khoản để quyết định trang đích.
            $role = strtolower($user->getRole());
            $redirectUrl = AuthMiddleware::dashboardUrl($role);
            if ($redirectUrl === null) {
                $_SESSION['flash_error'] = "Vai trò tài khoản không hợp lệ.";
                header('Location: ' . Config::url('/auth/login.php'));
                exit;
            }

            // Đổi ID phiên khi cấp quyền đăng nhập. Những GET sau dùng user_id để đọc lại tài khoản.
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user->getId();
            $_SESSION['username'] = $user->getUsername();
            $_SESSION['email'] = $user->getEmail();
            $_SESSION['role'] = $role;
            $_SESSION['logged_in'] = true;

            header("Location: " . $redirectUrl);
            exit;
        } catch (PDOException $e) {
            // Lưu lỗi nội bộ vào nhật ký. Trang đăng nhập nhận thông báo để thử lại.
            error_log($e->getMessage());
            $_SESSION["flash_error"] = "Chưa thể đăng nhập. Vui lòng thử lại.";
            header('Location: ' . Config::url('/auth/login.php'));
            exit;
        }

    }
    /**
     * BƯỚC 1: Kiểm tra tính hợp lệ của Form đăng ký, sinh OTP và chuyển sang trang nhập OTP
     */
    public function initiateRegister(array $post): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $username = Form::text($post, 'username');
        $email = Form::text($post, 'email');
        $password = Form::text($post, 'password');
        $confirmPassword = Form::text($post, 'confirm_password');

        // Lưu lại thông tin cũ để người dùng không phải nhập lại nếu lỗi
        $_SESSION['old_input'] = [
            'username' => $username,
            'email' => $email
        ];

        // 1. Kiểm tra không được để trống
        if (!$username || !$email || !$password || !$confirmPassword) {
            $_SESSION['flash_error'] = "Vui lòng điền đầy đủ tất cả các trường!";
            header('Location: ' . Config::url('/auth/register.php'));
            exit();
        }

        // 2. Kiểm tra Regex Username (3-20 ký tự, chữ cái, số, gạch dưới)
        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
            $_SESSION['flash_error'] = "Tên đăng nhập từ 3 - 20 ký tự, chỉ gồm chữ cái, chữ số và gạch dưới (_)!";
            header('Location: ' . Config::url('/auth/register.php'));
            exit();
        }

        // 3. Kiểm tra Regex Email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['flash_error'] = "Địa chỉ email không đúng định dạng!";
            header('Location: ' . Config::url('/auth/register.php'));
            exit();
        }

        // 4. Kiểm tra Mật khẩu tối thiểu 8 ký tự và Regex (ít nhất 1 chữ cái và 1 chữ số)
        if (strlen($password) < 8 || !preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $password)) {
            $_SESSION['flash_error'] = "Mật khẩu tối thiểu 8 ký tự, phải bao gồm cả chữ cái và chữ số!";
            header('Location: ' . Config::url('/auth/register.php'));
            exit();
        }

        // 5. Kiểm tra mật khẩu xác nhận
        if ($password !== $confirmPassword) {
            $_SESSION['flash_error'] = "Mật khẩu xác nhận không khớp!";
            header('Location: ' . Config::url('/auth/register.php'));
            exit();
        }

        try {
            // 6. Kiểm tra Username đã tồn tại trong CSDL chưa
            $foundUser = $this->userController->findByUsername($username);
            if ($foundUser) {
                $_SESSION['flash_error'] = "Tên đăng nhập này đã có người sử dụng. Vui lòng chọn tên khác!";
                header('Location: ' . Config::url('/auth/register.php'));
                exit();
            }

            // 7. Kiểm tra Email đã tồn tại trong CSDL chưa
            $foundEmail = $this->userController->findByEmail($email);
            if ($foundEmail) {
                $_SESSION['flash_error'] = "Địa chỉ email này đã được sử dụng bởi một tài khoản khác!";
                header('Location: ' . Config::url('/auth/register.php'));
                exit();
            }

            // 8. Lưu thông tin đăng ký chờ xác thực vào Session (mật khẩu đã hash an toàn)
            $_SESSION['pending_register'] = [
                'username' => $username,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'tenant'
            ];

            // 9. Sinh mã OTP 6 số ngẫu nhiên
            $otpCode = (string) random_int(100000, 999999);

            // 10. Lưu thông tin OTP vào Session (hạn 5 phút)
            $_SESSION['register_otp'] = [
                'email' => $email,
                'code' => $otpCode,
                'expires_at' => time() + 300, // 5 phút
                'last_sent_at' => time(),
                'attempts' => 0
            ];

            // 11. Gửi email xác thực
            $sent = MailService::sendOtp($email, $otpCode);
            if (!$sent) {
                $_SESSION['flash_error'] = "Không thể gửi mã xác thực tới email của bạn. Vui lòng kiểm tra lại địa chỉ email hoặc thử lại!";
                header('Location: ' . Config::url('/auth/register.php'));
                exit();
            }

            // Xóa session input cũ khi thành công
            unset($_SESSION['old_input']);

            // Chuyển hướng sang trang nhập mã OTP
            header('Location: ' . Config::url('/auth/verify_otp.php'));
            exit();

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $_SESSION['flash_error'] = "Chưa thể đăng ký. Vui lòng thử lại.";
            header('Location: ' . Config::url('/auth/register.php'));
            exit();
        }
    }

    /**
     * BƯỚC 2: Kiểm tra mã OTP và hoàn tất lưu tài khoản vào CSDL
     */
    public function verifyOtp(array $post): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (empty($_SESSION['pending_register']) || empty($_SESSION['register_otp'])) {
            $_SESSION['flash_error'] = "Phiên đăng ký đã hết hạn. Vui lòng thực hiện lại từ đầu!";
            header('Location: ' . Config::url('/auth/register.php'));
            exit();
        }

        $otpInput = Form::text($post, 'otp');

        if (!$otpInput || strlen($otpInput) !== 6) {
            $_SESSION['flash_error'] = "Vui lòng nhập đầy đủ mã OTP gồm 6 chữ số!";
            header('Location: ' . Config::url('/auth/verify_otp.php'));
            exit();
        }

        // Kiểm tra hết hạn (5 phút)
        if (time() > $_SESSION['register_otp']['expires_at']) {
            $_SESSION['flash_error'] = "Mã xác thực OTP đã hết hạn. Vui lòng nhấn gửi lại mã mới!";
            header('Location: ' . Config::url('/auth/verify_otp.php'));
            exit();
        }

        // Kiểm tra số lần nhập sai
        if (($_SESSION['register_otp']['attempts'] ?? 0) >= 5) {
            unset($_SESSION['register_otp']);
            $_SESSION['flash_error'] = "Bạn đã nhập sai mã OTP quá 5 lần. Vui lòng yêu cầu gửi mã mới!";
            header('Location: ' . Config::url('/auth/verify_otp.php'));
            exit();
        }

        // So khớp mã OTP
        if ($_SESSION['register_otp']['code'] !== $otpInput) {
            $_SESSION['register_otp']['attempts'] = ($_SESSION['register_otp']['attempts'] ?? 0) + 1;
            $remaining = 5 - $_SESSION['register_otp']['attempts'];
            $_SESSION['flash_error'] = "Mã OTP không chính xác. Bạn còn {$remaining} lần thử!";
            header('Location: ' . Config::url('/auth/verify_otp.php'));
            exit();
        }

        // MÃ HỢP LỆ -> LƯU VÀO DATABASE
        $pending = $_SESSION['pending_register'];

        try {
            // Kiểm tra lại tính duy nhất trước khi insert
            if ($this->userController->findByUsername($pending['username'])) {
                $_SESSION['flash_error'] = "Tên đăng nhập này đã tồn tại trong hệ thống!";
                header('Location: ' . Config::url('/auth/register.php'));
                exit();
            }

            if ($this->userController->findByEmail($pending['email'])) {
                $_SESSION['flash_error'] = "Email này đã được đăng ký tài khoản khác!";
                header('Location: ' . Config::url('/auth/register.php'));
                exit();
            }

            $newUser = new User();
            $newUser->setUsername($pending['username']);
            $newUser->setEmail($pending['email']);
            $newUser->setPasswordHash($pending['password_hash']);
            $newUser->setRole($pending['role'] ?? 'tenant');

            $success = $this->userController->addUser($newUser);

            if ($success) {
                $registeredUsername = $pending['username'];
                // Dọn dẹp session tạm
                unset($_SESSION['pending_register'], $_SESSION['register_otp'], $_SESSION['old_input']);

                $_SESSION['registered_username'] = $registeredUsername;
                $_SESSION['flash_success'] = "Chúc mừng bạn đã xác thực email và đăng ký thành công!";
                header('Location: ' . Config::url('/auth/register_sucessful.php'));
                exit();
            }

            $_SESSION['flash_error'] = "Lỗi khi lưu tài khoản vào cơ sở dữ liệu. Vui lòng thử lại!";
            header('Location: ' . Config::url('/auth/verify_otp.php'));
            exit();

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $_SESSION['flash_error'] = "Lỗi hệ thống: " . $e->getMessage();
            header('Location: ' . Config::url('/auth/verify_otp.php'));
            exit();
        }
    }

    /**
     * API gửi lại mã OTP (hỗ trợ cả AJAX JSON hoặc Form submit)
     */
    public function resendOtp(array $post): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($post['format']) && $post['format'] === 'json');

        if (empty($_SESSION['pending_register']['email'])) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Phiên đăng ký đã hết hạn. Vui lòng quay lại đăng ký lại!']);
                exit;
            }
            $_SESSION['flash_error'] = "Phiên đăng ký đã hết hạn. Vui lòng đăng ký lại!";
            header('Location: ' . Config::url('/auth/register.php'));
            exit();
        }

        $email = $_SESSION['pending_register']['email'];

        // Kiểm tra cooldown 60s
        if (isset($_SESSION['register_otp']['last_sent_at'])) {
            $timeElapsed = time() - $_SESSION['register_otp']['last_sent_at'];
            if ($timeElapsed < 60) {
                $waitSec = 60 - $timeElapsed;
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['success' => false, 'message' => "Vui lòng đợi {$waitSec} giây trước khi gửi lại mã!"]);
                    exit;
                }
                $_SESSION['flash_error'] = "Vui lòng đợi {$waitSec} giây trước khi yêu cầu gửi lại mã!";
                header('Location: ' . Config::url('/auth/verify_otp.php'));
                exit();
            }
        }

        // Sinh mã mới
        $otpCode = (string) random_int(100000, 999999);
        $_SESSION['register_otp'] = [
            'email' => $email,
            'code' => $otpCode,
            'expires_at' => time() + 300,
            'last_sent_at' => time(),
            'attempts' => 0
        ];

        $sent = MailService::sendOtp($email, $otpCode);

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            if ($sent) {
                echo json_encode(['success' => true, 'message' => 'Mã xác thực mới đã được gửi về email của bạn!']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Không thể gửi email lúc này. Vui lòng thử lại!']);
            }
            exit;
        }

        if ($sent) {
            $_SESSION['flash_info'] = "Mã xác thực mới đã được gửi tới email của bạn!";
        } else {
            $_SESSION['flash_error'] = "Không thể gửi email lúc này. Vui lòng thử lại!";
        }
        header('Location: ' . Config::url('/auth/verify_otp.php'));
        exit();
    }

    // Giữ hàm registerAccount làm bí danh để tương thích
    public function registerAccount(array $post): bool
    {
        $this->initiateRegister($post);
        return true;
    }

    // Kết thúc phiên để trình duyệt không còn dùng lại quyền của tài khoản vừa đăng xuất.
    public static function logout(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }
        session_destroy();

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash_success'] = "Bạn đã đăng xuất khỏi hệ thống thành công!";
        header('Location: ' . Config::url('/auth/login.php'));
        exit();
    }
}
