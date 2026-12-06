<?php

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
        if (self::$instance === null) {
            $host = Config::get('DB_HOST', '127.0.0.1');
            $port = Config::get('DB_PORT', '3306');
            $dbname = Config::get('DB_DATABASE', 'qlnt');
            $username = Config::get('DB_USERNAME', 'root');
            $password = Config::get('DB_PASSWORD');
            $charset = Config::get('DB_CHARSET', 'utf8mb4');
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

            self::$instance = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        }

        return self::$instance;
    }
}
