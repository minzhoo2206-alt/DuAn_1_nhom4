<?php
declare(strict_types=1);
namespace App\Controllers\Integration;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\Integration\PublicProductImageRepository;

/** Local integration only. Production storage policy is not yet approved. */
final class PublicProductImageController
{
    public static function validKey(string $key): bool
    {
        return preg_match('/^[a-f0-9]{64}\.(jpg|png|webp)$/D', $key) === 1;
    }

    /** @return array{path:string,mime:string}|null */
    public static function resolveFile(string $directory, string $key): ?array
    {
        if (!self::validKey($key)) return null;
        $base = realpath($directory);
        if ($base === false || !is_dir($base)) return null;
        $candidate = $base . DIRECTORY_SEPARATOR . $key;
        if (is_link($candidate)) return null;
        $path = realpath($candidate);
        if ($path === false || dirname($path) !== $base || !is_file($path) || !is_readable($path)) return null;
        $mime = match(pathinfo($key, PATHINFO_EXTENSION)) {
            'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        };
        if ((new \finfo(FILEINFO_MIME_TYPE))->file($path) !== $mime) return null;
        $info = @getimagesize($path);
        if (!$info || ($info['mime'] ?? null) !== $mime) return null;
        return ['path' => $path, 'mime' => $mime];
    }

    public function show(Request $request, Response $response, array $params): void
    {
        header('Cache-Control: no-store');
        $key = $params['key'] ?? '';
        // Do not use the shared iNET database or expose this test route remotely.
        if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            || ($_ENV['DB_HOST'] ?? '') !== '127.0.0.1'
            || ($_ENV['DB_DATABASE'] ?? '') !== 'fourtech_admin_test'
            || !is_string($key) || !self::validKey($key)) {
            $response->html('404 - Image not found.', 404); return;
        }
        $db = Database::connection();
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'fourtech_admin_test'
            || !(new PublicProductImageRepository($db))->isVisible($key)) {
            $response->html('404 - Image not found.', 404); return;
        }
        $file = self::resolveFile(dirname(__DIR__, 3) . '/storage/admin-task22-images', $key);
        if ($file === null) { $response->html('404 - Image not found.', 404); return; }
        http_response_code(200);
        header('Content-Type: ' . $file['mime']);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($file['path']);
    }
}
