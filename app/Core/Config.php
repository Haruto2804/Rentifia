<?php

namespace App\Core;

final class Config
{
    private static ?array $fileValues = null;

    public static function get(string $key, string $default = ''): string
    {
        if (isset($_ENV[$key])) {
            return (string) $_ENV[$key];
        }

        $value = getenv($key);
        if ($value !== false) {
            return $value;
        }

        self::$fileValues ??= self::readEnv();
        return self::$fileValues[$key] ?? $default;
    }

    public static function basePath(): string
    {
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
        return self::basePath() . '/' . ltrim($path, '/');
    }

    public static function assetUrl(string $path): string
    {
        $asset = '/assets/' . ltrim($path, '/');
        $file = dirname(__DIR__, 2) . '/public' . $asset;
        $modified = is_file($file) ? filemtime($file) : false;

        return self::url($asset) . ($modified === false ? '' : '?v=' . $modified);
    }

    private static function readEnv(): array
    {
        $path = dirname(__DIR__, 2) . '/.env';
        if (!is_readable($path)) {
            return [];
        }

        $values = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim(ltrim($line, "\xEF\xBB\xBF"));
            if (str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = array_map('trim', explode('=', $line, 2));
            if (!preg_match('/^[A-Z_][A-Z0-9_]*$/D', $key)) {
                continue;
            }

            $quote = $value[0] ?? '';
            if (strlen($value) >= 2 && ($quote === '"' || $quote === "'") && str_ends_with($value, $quote)) {
                $value = substr($value, 1, -1);
            }
            $values[$key] = $value;
        }

        return $values;
    }
}
