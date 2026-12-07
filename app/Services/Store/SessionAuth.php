<?php
declare(strict_types=1);

namespace App\Services\Store;

final class SessionAuth
{
    public static function id(): ?int
    {
        $user = $_SESSION['user'] ?? null;

        if (!is_array($user)) {
            return null;
        }

        $id = $user['id'] ?? null;

        return is_int($id) && $id > 0 ? $id : null;
    }

    public static function login(int $id): void
    {
        if ($id <= 0) {
            throw new \InvalidArgumentException('ID người dùng không hợp lệ.');
        }

        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id' => $id,
            'role' => 'customer',
        ];

        CsrfService::rotate();
    }

    public static function logout(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();

            setcookie(session_name(), '', [
                'expires' => time() - 3600,
                'path' => $p['path'],
                'domain' => $p['domain'],
                'secure' => (bool) $p['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        session_destroy();
    }
}
