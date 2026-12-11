<?php

// Quản lý tệp giấy tờ cư dân. Quyền truy cập hồ sơ được xác định ở controller.

namespace App\Services;

use finfo;
use InvalidArgumentException;
use RuntimeException;

final class TenantDocuments
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const MAX_BYTES = 2 * 1024 * 1024;

    // Xác thực loại ảnh, kích thước và khóa lưu để mỗi tệp có đường dẫn do máy chủ đặt.
    public static function upload(?array $file): ?string
    {
        if ($file === null || ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $source = $file['tmp_name'] ?? null;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($source)
            || !is_uploaded_file($source) || ($file['size'] ?? 0) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Chọn ảnh JPEG, PNG hoặc WebP tối đa 2 MB.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($source);
        if (!is_string($mime) || !isset(self::TYPES[$mime]) || @getimagesize($source) === false) {
            throw new InvalidArgumentException('Ảnh giấy tờ cần là tệp JPEG, PNG hoặc WebP hợp lệ.');
        }

        $directory = self::directory();
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Không tạo được kho ảnh giấy tờ.');
        }

        $key = bin2hex(random_bytes(24)) . '.' . self::TYPES[$mime];
        if (!move_uploaded_file($source, $directory . '/' . $key)) {
            throw new RuntimeException('Không lưu được ảnh giấy tờ.');
        }
        return $key;
    }

    // Xuất tệp cho trình duyệt sau khi controller đã xác nhận quyền đối với hồ sơ.
    public static function send(?string $key): bool
    {
        $path = self::path($key);
        if ($path === null || !is_readable($path)) {
            return false;
        }

        $type = array_search(pathinfo($path, PATHINFO_EXTENSION), self::TYPES, true);
        header('Content-Type: ' . $type);
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        return true;
    }

    // Dọn tệp khi bị thay thế hoặc khi lưu hồ sơ không thành công.
    public static function remove(string $key): void
    {
        $path = self::path($key);
        if ($path !== null && is_file($path) && !@unlink($path)) {
            error_log('Rentifia: chưa dọn được tệp giấy tờ.');
        }
    }

    private static function directory(): string
    {
        return dirname(__DIR__, 2) . '/storage/tenant_documents';
    }

    // Ánh xạ khóa lưu trữ hợp lệ vào thư mục tài liệu cư dân.
    private static function path(?string $key): ?string
    {
        return $key !== null && preg_match('/^[0-9a-f]{48}\.(?:jpg|png|webp)$/D', $key)
            ? self::directory() . '/' . $key
            : null;
    }
}
