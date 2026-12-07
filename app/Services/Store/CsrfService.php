<?php
declare(strict_types=1);

namespace App\Services\Store;

final class CsrfService
{
    public static function token(): string
    {
        if (
            !isset($_SESSION['_csrf_token']) ||
            !is_string($_SESSION['_csrf_token'])
        ) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf_token'];
    }

    public static function verify(mixed $token): bool
    {
        $expected = $_SESSION['_csrf_token'] ?? null;

        return is_string($token)
            && is_string($expected)
            && $expected !== ''
            && hash_equals($expected, $token);
    }

    public static function rotate(): void
    {
        unset($_SESSION['_csrf_token']);
    }
}
