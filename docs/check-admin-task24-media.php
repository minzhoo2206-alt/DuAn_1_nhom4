<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__) . '/app/Controllers/Integration/PublicProductImageController.php';
use App\Controllers\Integration\PublicProductImageController as Media;

$n = 0;
function check(bool $ok, string $label): void {
    global $n;
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$n; echo "[OK] $label\n";
}
$dir = sys_get_temp_dir() . '/fourtech-media-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
$key = str_repeat('a', 64) . '.png';
$fake = str_repeat('b', 64) . '.png';
$wrong = str_repeat('c', 64) . '.jpg';
$missing = str_repeat('d', 64) . '.png';
$link = str_repeat('e', 64) . '.png';
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jV1sAAAAASUVORK5CYII=', true);
try {
    file_put_contents($dir . '/' . $key, $png);
    file_put_contents($dir . '/' . $fake, '<?php echo "bad";');
    file_put_contents($dir . '/' . $wrong, $png);
    check(Media::validKey($key), 'valid PNG key');
    check(Media::validKey(str_repeat('a', 64) . '.webp'), 'valid WebP key');
    check(Media::validKey(str_repeat('a', 64) . '.jpg'), 'valid JPEG key');
    check(!Media::validKey('../' . $key), 'reject path traversal');
    check(!Media::validKey(str_repeat('a', 64) . '.php'), 'reject PHP extension');
    check(!Media::validKey(str_repeat('a', 64) . '.svg'), 'reject SVG extension');
    check(!Media::validKey(str_repeat('a', 63) . '.png'), 'reject short key');
    check(Media::resolveFile($dir, $key)['mime'] === 'image/png', 'read real PNG');
    check(Media::resolveFile($dir, $missing) === null, 'missing file');
    check(Media::resolveFile($dir, $fake) === null, 'reject disguised PHP');
    check(Media::resolveFile($dir, $wrong) === null, 'reject MIME mismatch');
    if (function_exists('symlink') && @symlink($dir . '/' . $key, $dir . '/' . $link)) {
        check(Media::resolveFile($dir, $link) === null, 'reject symlink');
    } else {
        echo "[SKIP] symlink unavailable on this system\n";
    }
    echo "PASS $n TASK 24 MEDIA CHECKS (offline only)\n";
} finally {
    foreach ([$key, $fake, $wrong, $link] as $name) {
        $path = $dir . '/' . $name;
        if (is_file($path) || is_link($path)) unlink($path);
    }
    rmdir($dir);
}
