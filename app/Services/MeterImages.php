<?php

namespace App\Services;

use finfo;
use InvalidArgumentException;
use RuntimeException;

final class MeterImages
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const MAX_BYTES = 2 * 1024 * 1024;

    public static function upload(?array $file): ?string
    {
        if ($file === null || ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $source = $file['tmp_name'] ?? null;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($source)
            || !is_uploaded_file($source) || ($file['size'] ?? 0) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Chọn ảnh công tơ JPEG, PNG hoặc WebP tối đa 2 MB.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($source);
        if (!is_string($mime) || !isset(self::TYPES[$mime]) || @getimagesize($source) === false) {
            throw new InvalidArgumentException('Ảnh công tơ cần là tệp JPEG, PNG hoặc WebP hợp lệ.');
        }

        $directory = self::directory();
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Không tạo được kho ảnh công tơ.');
        }

        $key = bin2hex(random_bytes(24)) . '.' . self::TYPES[$mime];
        if (!move_uploaded_file($source, $directory . '/' . $key)) {
            throw new RuntimeException('Không lưu được ảnh công tơ.');
        }
        return $key;
    }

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

    public static function remove(?string $key): void
    {
        $path = self::path($key);
        if ($path !== null && is_file($path) && !@unlink($path)) {
            error_log('Rentifia: chưa dọn được tệp ảnh công tơ.');
        }
    }

    public static function isLocalKey(?string $value): bool
    {
        return $value !== null && (bool) preg_match('/^[0-9a-f]{48}\.(?:jpg|png|webp)$/D', $value);
    }

    private static function directory(): string
    {
        return dirname(__DIR__, 2) . '/storage/meter_images';
    }

    private static function path(?string $key): ?string
    {
        return self::isLocalKey($key) ? self::directory() . '/' . $key : null;
    }
}
