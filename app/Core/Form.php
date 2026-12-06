<?php

namespace App\Core;

final class Form
{
    public static function text(array $input, string $name): string
    {
        $value = $input[$name] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    public static function id(mixed $value): ?int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    public static function token(): string
    {
        return $_SESSION['management_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function hasValidToken(): bool
    {
        return hash_equals(self::token(), self::text($_POST, 'csrf_token'));
    }
}
