<?php

// Cung cấp cấu hình, đường dẫn gốc và URL dùng chung cho các màn hình PHP.

namespace App\Core;

final class Config
{
    private static ?array $fileValues = null;

    public static function get(string $key, string $default = ''): string
    {
        // Thứ tự ưu tiên là cấu hình PHP, môi trường của tiến trình, rồi đến tệp .env.
        if (isset($_ENV[$key])) {
            return (string) $_ENV[$key];
        }

        $value = getenv($key);
        if ($value !== false) {
            return $value;
        }

        // Chỉ đọc tệp khi cần và giữ lại kết quả trong lần xử lý yêu cầu hiện tại.
        self::$fileValues ??= self::readEnv();
        return self::$fileValues[$key] ?? $default;
    }

    public static function basePath(): string
    {
        // Ví dụ http://localhost/Rentifia/public có đường dẫn ứng dụng là /Rentifia.
        $path = (string) parse_url(self::get('APP_URL', 'http://localhost/Rentifia'), PHP_URL_PATH);
        $path = rtrim($path, '/');

        // APP_URL trước đây trỏ tới /Rentifia/public trên WAMP.
        if (str_ends_with($path, '/public')) {
            $path = substr($path, 0, -strlen('/public'));
        }

        if ($path !== '' && !preg_match('~^(?:/[a-zA-Z0-9._\~-]+)+$~D', $path)) {
            throw new \RuntimeException('Đường dẫn trong APP_URL không hợp lệ.');
        }

        return $path;
    }

    public static function url(string $path = '/'): string
    {
        // Chuẩn hóa dấu / giữa đường dẫn ứng dụng và đường dẫn màn hình.
        return self::basePath() . '/' . ltrim($path, '/');
    }

    private static function readEnv(): array
    {
        $envFile = dirname(__DIR__, 2) . '/.env';
        if (!is_readable($envFile)) {
            return [];
        }

        $values = [];
        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            // Bỏ dấu BOM, khoảng trắng và các dòng chú thích.
            $line = trim(ltrim($line, "\xEF\xBB\xBF"));
            if (str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            // Chỉ tách ở dấu = đầu tiên vì giá trị có thể chứa thêm dấu =.
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            if (!preg_match('/^[A-Z_][A-Z0-9_]*$/D', $key)) {
                continue;
            }

            // Bỏ cặp nháy bao ngoài, chẳng hạn chuỗi JSON trong cấu hình SePay.
            $quote = $value[0] ?? '';
            if (strlen($value) >= 2 && ($quote === '"' || $quote === "'") && str_ends_with($value, $quote)) {
                $value = substr($value, 1, -1);
            }
            $values[$key] = $value;
        }

        return $values;
    }
}
