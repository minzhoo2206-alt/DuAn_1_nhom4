<?php

declare(strict_types=1);

use App\Services\Admin\WarehouseAdminService as S;
use App\Repositories\Admin\WarehouseAdminRepository;

require __DIR__ . '/../app/Repositories/Admin/WarehouseAdminRepository.php';
require __DIR__ . '/../app/Services/Admin/WarehouseAdminService.php';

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
    $valid = ['code'=>'KHO-01','name'=>'Kho A','address'=>'Cần Thơ'];
    check(S::validate(['code'=>' kho-01 ', 'name'=>' Kho A ', 'address'=>' Cần Thơ ']) === $valid, 'normalize valid input');
    check(S::validate(array_replace($valid,['name'=>str_repeat('Đ',150)]))['name'] === str_repeat('Đ',150), '150 Unicode characters in name');
    check(strlen(S::validate(array_replace($valid,['code'=>str_repeat('A',40)]))['code']) === 40, '40-character code');
    check(S::validate(array_replace($valid,['address'=>str_repeat('Đ',255)]))['address'] === str_repeat('Đ',255), '255 Unicode characters in address');
    foreach (['', 'A B', '../A', 'Đ', str_repeat('A',41), ['A'], '_A'] as $i => $bad) {
        rejects(fn()=>S::validate(array_replace($valid,['code'=>$bad])), 'reject bad code ' . ($i+1));
    }
    foreach (['', '   ', "A\nB", str_repeat('Đ',151), ['A'], "\xff", "\u{00A0}"] as $i => $bad) {
        rejects(fn()=>S::validate(array_replace($valid,['name'=>$bad])), 'reject bad name ' . ($i+1));
    }
    foreach (['', '   ', "A\nB", str_repeat('Đ',256), ['A'], "\xff", "\u{00A0}", null] as $i => $bad) {
        rejects(fn()=>S::validate(array_replace($valid,['address'=>$bad])), 'reject bad address ' . ($i+1));
    }
    check(S::validate($valid + ['created_by'=>99,'updated_by'=>99,'deleted_at'=>'2026-01-01','id'=>99]) === $valid, 'whitelist excludes audit and lifecycle input');
    check(S::normalizeSearch('  Cần Thơ  ') === 'Cần Thơ', 'normalize search');
    check(S::normalizeSearch('') === '', 'empty search');
    rejects(fn()=>S::normalizeSearch(str_repeat('A',201)), 'reject long search');
    rejects(fn()=>S::normalizeSearch("A\0B"), 'reject control characters in search');
    echo "PASS $passed TASK 24 WAREHOUSE CHECKS (offline validation only)\n";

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
        $engine = $db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'warehouses'")->fetchColumn();
        if (strtoupper((string)$engine) !== 'INNODB') { throw new RuntimeException('STOP: warehouses must use InnoDB.'); }
        $actor = (int)$db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
        if ($actor <= 0) { throw new RuntimeException('STOP: no existing local user for audit FK.'); }
        $repo = new WarehouseAdminRepository($db);
        $service = new S($repo);
        $code = 'TEST-KHO-' . strtoupper(bin2hex(random_bytes(8)));
        $db->beginTransaction();
        try {
            $start = $passed;
            $id = $service->save(['code'=>$code,'name'=>'Warehouse integration test','address'=>'Test address ' . $code], $actor);
            $row = $service->find($id);
            check($id > 0 && $row !== null && $row['code'] === $code && $row['address'] === 'Test address ' . $code, 'DB create and find');
            check((int)$row['created_by'] === $actor && (int)$row['updated_by'] === $actor, 'DB audit IDs');
            rejects(fn()=>$service->save(['code'=>$code,'name'=>'Duplicate','address'=>'Duplicate address'], $actor), 'DB reject duplicate');
            $service->save(['code'=>$code,'name'=>'Warehouse updated','address'=>'Updated address ' . $code], $actor, $id);
            $updated = $service->find($id);
            check($updated['name'] === 'Warehouse updated' && $updated['address'] === 'Updated address ' . $code, 'DB update');
            $list = $service->listing($code, 999, 10);
            check($list['total'] === 1 && $list['page'] === 1 && (int)$list['warehouses'][0]['id'] === $id, 'DB search and pagination');
            check($service->listing($code . '%')['total'] === 0, 'DB literal LIKE wildcard');
            check($service->listing('Updated address ' . $code)['total'] === 1, 'DB search by address');
            $dbChecks = $passed - $start;
        } finally {
            if ($db->inTransaction()) { $db->rollBack(); }
        }
        check($repo->find($id) === null, 'DB rollback removed test record');
        echo 'PASS ' . ($dbChecks+1) . " TASK 24 WAREHOUSE DB CHECKS (local transaction rolled back; ID sequence may advance)\n";
    }
} catch (Throwable $e) {
    // Avoid exposing DSN, credentials or SQL error details.
    fwrite(STDERR, ($e instanceof PDOException ? 'FAIL: database operation failed (SQLSTATE ' . $e->getCode() . ')' : $e->getMessage()) . PHP_EOL);
    exit(1);
}
