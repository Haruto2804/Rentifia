<?php

// Đọc và ghi bảng users qua PDO. Các trang gọi AuthMiddleware để kiểm tra quyền trước khi vào đây.
namespace App\Controllers\Admin;

require_once __DIR__ . '/../../Core/Database.php';
require_once __DIR__ . '/../../Models/User.php';
use App\Core\Database;
use App\Model\User;
use PDO;
use PDOException;
class UserController
{
    private ?PDO $conn = null;

    public function __construct()
    {
        $this->conn = Database::getConnection();
    }

    // Trả các tài khoản dưới dạng đối tượng User, cùng kiểu dữ liệu với thao tác tìm một tài khoản.
    public function getAll(): array
    {
        try {
            $statement = $this->conn->query("SELECT * FROM users");
            $data = $statement->fetchAll(PDO::FETCH_ASSOC);

            return $data ?: [];
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return [];
        }
    }

    // Tìm theo ID từ session để kiểm lại trạng thái tài khoản trên máy chủ.
    public function findById(int $id): ?User
    {
        try {
            $statement = $this->conn->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
            $statement->execute(['id' => $id]);
            $data = $statement->fetch(PDO::FETCH_ASSOC);
            // Kiểm tra nếu không có bản ghi thì return null ngay
            if (!$data) {
                return null;
            }
            return $this->hydrateUser($data);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return null;
        }
    }

    // Xác nhận tài khoản còn tồn tại rồi thực hiện câu lệnh xóa theo ID.
    public function deleteById(int $id): bool
    {
        $foundUser = $this->findById($id);
        if (!$foundUser) {
            return false;
        }
        try {
            $statement = $this->conn->prepare("DELETE FROM users WHERE id = :id");
            return $statement->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return false;
        }
    }
    // Ghi đối tượng User bằng câu lệnh có tham số. Mật khẩu đưa vào đây đã được băm.
    public function addUser(User $user): bool
    {
        try {
            $sql = "INSERT INTO users (username, password_hash, email, role, is_active) 
                VALUES (:username, :password_hash, :email, :role, :is_active)";
            $statement = $this->conn->prepare($sql);
            return $statement->execute([
                'username' => $user->getUsername(),
                'password_hash' => $user->getPasswordHash(),
                'email' => $user->getEmail(),
                'role' => $user->getRole(),
                'is_active' => $user->getIsActive() ? 1 : 0
            ]);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return false;
        }
    }
    // Cập nhật thông tin theo ID hiện có để giữ liên kết với hồ sơ và lịch sử nghiệp vụ.
    public function updateUser(User $user): bool
    {
        $foundUser = $this->findById($user->getId());
        if (!$foundUser) {
            return false;
        }
        try {
            $sql = "UPDATE users 
                    SET username = :username, 
                        email = :email, 
                        role = :role, 
                        is_active = :is_active 
                    WHERE id = :id";
            $statement = $this->conn->prepare($sql);
            return $statement->execute([
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'email' => $user->getEmail(),
                'role' => $user->getRole(),
                'is_active' => $user->getIsActive() ? 1 : 0
            ]);

        } catch (PDOException $e) {
            error_log($e->getMessage());
            return false;
        }
    }
    // Kiểm tra tài khoản rồi băm mật khẩu mới trước khi lưu.
    public function changePassword(int $id, string $newPassword): bool
    {
        if (trim($newPassword) === '') {
            return false;
        }

        $foundUser = $this->findById($id);
        if (!$foundUser) {
            return false;
        }

        try {
            $password_hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $sql = "UPDATE users
                    SET password_hash = :password_hash
                    WHERE id = :id";
            $statement = $this->conn->prepare($sql);
            return $statement->execute([
                'password_hash' => $password_hash,
                'id' => $id
            ]);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return false;
        }
    }
    // Tách dữ liệu người dùng nhập khỏi câu SQL qua tham số bind.
    public function findByUsername(string $username): ?User
    {
        try {
            $sql = "SELECT * FROM users WHERE username = :username LIMIT 1";
            $statement = $this->conn->prepare($sql);
            $statement->execute(['username' => $username]);
            $data = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                return null;
            }
            return $this->hydrateUser($data);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return null;
        }
    }

    // Tra một tài khoản theo địa chỉ email bằng cùng cách ánh xạ như tra theo tên.
    public function findByEmail(string $email): ?User
    {
        try {
            $sql = "SELECT * FROM users WHERE email = :email LIMIT 1";
            $statement = $this->conn->prepare($sql);
            $statement->execute(['email' => $email]);
            $data = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                return null;
            }
            return $this->hydrateUser($data);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return null;
        }
    }

    // Chuyển hàng MySQL thành đối tượng User với đúng kiểu cho ID, trạng thái và vai trò.
    private function hydrateUser(array $data): User
    {
        return (new User())
            ->setId((int) $data['id'])
            ->setUsername((string) $data['username'])
            ->setPasswordHash((string) $data['password_hash'])
            ->setEmail((string) $data['email'])
            ->setRole($data['role'] ?? 'tenant')
            ->setResetToken($data['reset_token'] ?? null)
            ->setIsActive((bool) ($data['is_active'] ?? true))
            ->setCreatedAt($data['created_at'] ?? null)
            ->setUpdatedAt($data['updated_at'] ?? null);
    }
}
?>
