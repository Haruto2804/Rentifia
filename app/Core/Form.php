<?php

// Đọc dữ liệu từ GET hoặc POST và kiểm tra mã chống giả mạo của biểu mẫu.

namespace App\Core;

final class Form
{
    public static function text(array $input, string $name): string
    {
        // Biểu mẫu có thể gửi cả mảng. Chỉ cắt khoảng trắng khi giá trị là chuỗi.
        $value = $input[$name] ?? '';
        if (!is_string($value)) {
            return '';
        }

        return trim($value);
    }

    public static function id(mixed $value): ?int
    {
        // Dùng cho khóa chính của bảng. Giá trị sai định dạng hoặc nhỏ hơn 1 trả về null.
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    public static function token(): string
    {
        // Nhiều biểu mẫu trong cùng phiên dùng chung một mã chống gửi yêu cầu giả mạo (CSRF).
        if (!isset($_SESSION['management_csrf'])) {
            $_SESSION['management_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['management_csrf'];
    }

    public static function hasValidToken(): bool
    {
        // So mã trên máy chủ với trường ẩn do biểu mẫu POST gửi lên.
        $sessionToken = self::token();
        $submittedToken = self::text($_POST, 'csrf_token');
        return hash_equals($sessionToken, $submittedToken);
    }
}
