<?php

// Kết nối MySQL bằng PDO. Model nhận kết nối này để truy vấn và mở giao dịch nghiệp vụ.

namespace App\Core;

use PDO;

require_once __DIR__ . '/Config.php';

class Database
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    private function __clone()
    {
    }

    public static function getConnection(): PDO
    {
        // Các model dùng lại kết nối này, nhờ đó có thể đọc và ghi trong cùng giao dịch MySQL.
        if (self::$instance !== null) {
            return self::$instance;
        }

        // Đọc địa chỉ máy chủ, tên cơ sở dữ liệu và thông tin đăng nhập qua Config.
        $host = Config::get('DB_HOST', '127.0.0.1');
        $port = Config::get('DB_PORT', '3306');
        $databaseName = Config::get('DB_DATABASE', 'qlnt');
        $username = Config::get('DB_USERNAME', 'root');
        $password = Config::get('DB_PASSWORD');
        $charset = Config::get('DB_CHARSET', 'utf8mb4');
        $dsn = "mysql:host={$host};port={$port};dbname={$databaseName};charset={$charset}";

        self::$instance = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, // Lỗi SQL đi vào catch của nghiệp vụ.
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, // Dùng tên cột để đọc kết quả.
            PDO::ATTR_EMULATE_PREPARES => false, // MySQL xử lý câu lệnh và tham số bind.
        ]);

        return self::$instance;
    }
}
