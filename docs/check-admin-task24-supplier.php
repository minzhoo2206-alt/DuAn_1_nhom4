<?php

declare(strict_types=1);

use App\Services\Admin\SupplierAdminService as S;
use App\Repositories\Admin\SupplierAdminRepository;

require __DIR__ . '/../app/Repositories/Admin/SupplierAdminRepository.php';
require __DIR__ . '/../app/Services/Admin/SupplierAdminService.php';

$passed = 0;
function check(bool $ok, string $label): void {
    global $passed;
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    ++$passed;
    echo '[OK] ' . $label . PHP_EOL;
}
function rejects(callable $fn, string $label): void {
    try { $fn(); } catch (InvalidArgumentException) { check(true, $label); return; }
    check(false, $label);
}
try {
    check(S::validate(['code'=>' ncc-01 ', 'name'=>' Công ty A ']) === ['code'=>'NCC-01','name'=>'Công ty A'], 'normalize valid input');
    check(S::validate(['code'=>'NCC_01','name'=>str_repeat('Đ',200)])['name'] === str_repeat('Đ',200), '200 Unicode characters');
    check(strlen(S::validate(['code'=>str_repeat('A',50),'name'=>'A'])['code']) === 50, '50-character code');
    foreach (['', 'A B', '../A', 'Đ', str_repeat('A',51), ['A'], '_A'] as $i => $bad) {
        rejects(fn()=>S::validate(['code'=>$bad,'name'=>'A']), 'reject bad code ' . ($i+1));
    }
    foreach (['', '   ', "A\nB", str_repeat('Đ',201), ['A'], "\xff", "\u{00A0}"] as $i => $bad) {
        rejects(fn()=>S::validate(['code'=>'A','name'=>$bad]), 'reject bad name ' . ($i+1));
    }
    check(S::validate(['code'=>'A','name'=>'B','created_by'=>99,'contact_ciphertext'=>'plaintext']) === ['code'=>'A','name'=>'B'], 'whitelist excludes audit and contact input');
    check(S::normalizeSearch('  Nhà cung cấp  ') === 'Nhà cung cấp', 'normalize search');
    check(S::normalizeSearch('') === '', 'empty search');
    rejects(fn()=>S::normalizeSearch(str_repeat('A',201)), 'reject long search');
    rejects(fn()=>S::normalizeSearch("A\0B"), 'reject control characters in search');
    echo "PASS $passed TASK 24 SUPPLIER CHECKS (offline validation only)\n";

    if (in_array('--db', $argv, true)) {
        require __DIR__ . '/../vendor/autoload.php';
        Dotenv\Dotenv::createImmutable(dirname(__DIR__))->load();
        if (($_ENV['DB_HOST'] ?? '') !== '127.0.0.1' || ($_ENV['DB_DATABASE'] ?? '') !== 'fourtech_admin_test' || (string)($_ENV['DB_PORT'] ?? '3306') !== '3306') {
            throw new RuntimeException('STOP: only local fourtech_admin_test on 127.0.0.1:3306 is allowed.');
        }
        $db = App\Core\Database::connection();
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'fourtech_admin_test') {
            throw new RuntimeException('STOP: wrong selected database.');
        }
        $engine = $db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'suppliers'")->fetchColumn();
        if (strtoupper((string)$engine) !== 'INNODB') { throw new RuntimeException('STOP: suppliers must use InnoDB.'); }
        $actor = (int)$db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
        if ($actor <= 0) { throw new RuntimeException('STOP: no existing local user for audit FK.'); }
        $repo = new SupplierAdminRepository($db);
        $service = new S($repo);
        $code = 'TEST-NCC-' . strtoupper(bin2hex(random_bytes(8)));
        $db->beginTransaction();
        try {
            $start = $passed;
            $id = $service->save(['code'=>$code,'name'=>'Supplier integration test'], $actor);
            $row = $service->find($id);
            check($id > 0 && $row !== null && $row['code'] === $code, 'DB create and find');
            check((int)$row['created_by'] === $actor && (int)$row['updated_by'] === $actor, 'DB audit IDs');
            rejects(fn()=>$service->save(['code'=>$code,'name'=>'Duplicate'], $actor), 'DB reject duplicate');
            $service->save(['code'=>$code,'name'=>'Supplier updated'], $actor, $id);
            check($service->find($id)['name'] === 'Supplier updated', 'DB update');
            $list = $service->listing($code, 999, 10);
            check($list['total'] === 1 && $list['page'] === 1 && (int)$list['suppliers'][0]['id'] === $id, 'DB search and pagination');
            check($service->listing($code . '%')['total'] === 0, 'DB literal LIKE wildcard');
            $check = $db->prepare('SELECT contact_ciphertext IS NULL FROM suppliers WHERE id = :id');
            $check->execute(['id'=>$id]);
            check((int)$check->fetchColumn() === 1, 'DB contact remains NULL');
            $dbChecks = $passed - $start;
        } finally {
            if ($db->inTransaction()) { $db->rollBack(); }
        }
        check($repo->find($id) === null, 'DB rollback removed test record');
        echo 'PASS ' . ($dbChecks+1) . " TASK 24 SUPPLIER DB CHECKS (local transaction rolled back; ID sequence may advance)\n";
    }
} catch (Throwable $e) {
    // Avoid exposing DSN, credentials or SQL error details.
    fwrite(STDERR, ($e instanceof PDOException ? 'FAIL: database operation failed (SQLSTATE ' . $e->getCode() . ')' : $e->getMessage()) . PHP_EOL);
    exit(1);
}
