<?php
declare(strict_types=1);

use App\Services\Admin\StockReceiptAdminService as S;
use App\Repositories\Admin\StockReceiptAdminRepository as R;
require __DIR__.'/../app/Repositories/Admin/StockReceiptAdminRepository.php';
require __DIR__.'/../app/Services/Admin/StockReceiptAdminService.php';

$passed=0;
function check(bool $ok,string $label): void {
    global $passed;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$passed;
    echo '[OK] '.$label.PHP_EOL;
}
function rejects(callable $fn,string $label): void {
    try { $fn(); } catch (InvalidArgumentException) { check(true,$label); return; }
    check(false,$label);
}
try {
    $valid=['warehouse_id'=>'1','supplier_id'=>'2','reference'=>' Test receipt ','items'=>[['variant_id'=>'3','quantity'=>'2','unit_cost'=>'1000000.5']]];
    $normalized=['warehouse_id'=>1,'supplier_id'=>2,'reference'=>'Test receipt','items'=>[['variant_id'=>3,'quantity'=>2,'unit_cost'=>'1000000.50']]];
    check(S::validate($valid)===$normalized,'normalize receipt');
    check(S::validate(array_replace($valid,['supplier_id'=>'','reference'=>'']))['supplier_id']===null,'optional supplier');
    check(S::validate(array_replace($valid,['reference'=>'']))['reference']===null,'optional reference');
    check(S::validate(array_replace($valid,['reference'=>str_repeat('Đ',100)]))['reference']===str_repeat('Đ',100),'100 Unicode reference characters');
    check(S::validate($valid+['status'=>'approved','created_by'=>999,'approved_by'=>999,'public_id'=>'fake'])===$normalized,'whitelist excludes status, UUID and audit fields');
    check(S::validateCost('9999999999999.99')==='9999999999999.99','maximum DECIMAL(15,2)');
    check(S::validateCost('0.01')==='0.01','minimum positive cost');
    check(S::validateCost(25000)==='25000.00','integer VND to exact decimal');
    foreach (['0','0.00','-1','1.001','10000000000000','1e3','1,000',1.5,[],null] as $i=>$bad) rejects(fn()=>S::validateCost($bad),'reject invalid cost '.($i+1));
    foreach ([0,-1,'1e2','01',[],true,'99999999999999999999'] as $i=>$bad) rejects(fn()=>S::validate(array_replace($valid,['warehouse_id'=>$bad])),'reject invalid warehouse '.($i+1));
    foreach ([0,-1,'1.5','10001',[],true] as $i=>$bad) rejects(fn()=>S::validate(array_replace($valid,['items'=>[array_replace($valid['items'][0],['quantity'=>$bad])]])),'reject invalid quantity '.($i+1));
    rejects(fn()=>S::validate(array_replace($valid,['items'=>[]])),'reject empty receipt');
    rejects(fn()=>S::validate(array_replace($valid,['items'=>array_fill(0,51,$valid['items'][0])])),'reject over 50 lines');
    rejects(fn()=>S::validate(array_replace($valid,['items'=>[$valid['items'][0],$valid['items'][0]]])),'reject duplicate variant');
    rejects(fn()=>S::validate(array_replace($valid,['items'=>[array_replace($valid['items'][0],['variant_id'=>0])]])),'reject zero variant');
    rejects(fn()=>S::validate(array_replace($valid,['supplier_id'=>[]])),'reject malformed supplier');
    rejects(fn()=>S::validate(array_replace($valid,['reference'=>str_repeat('Đ',101)])),'reject long reference');
    rejects(fn()=>S::validate(array_replace($valid,['reference'=>"A\0B"])),'reject control characters');
    $multi=$valid; $multi['items'][]=['variant_id'=>2,'quantity'=>1,'unit_cost'=>'20'];
    check(array_column(S::validate($multi)['items'],'variant_id')===[2,3],'deterministic variant lock order');
    $uuid=S::uuid();
    check(preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/',$uuid)===1,'UUID v4');
    check($uuid!==S::uuid(),'distinct UUID');
    echo "PASS $passed TASK 24 STOCK RECEIPT CHECKS (offline validation only)\n";

    if (in_array('--db',$argv,true)) {
        require __DIR__.'/../vendor/autoload.php';
        Dotenv\Dotenv::createImmutable(dirname(__DIR__))->load();
        if (($_ENV['DB_HOST']??'')!=='127.0.0.1' || ($_ENV['DB_DATABASE']??'')!=='fourtech_admin_test' || (string)($_ENV['DB_PORT']??'3306')!=='3306') throw new RuntimeException('STOP: only local fourtech_admin_test on 127.0.0.1:3306 is allowed.');
        $db=App\Core\Database::connection();
        if ($db->query('SELECT DATABASE()')->fetchColumn()!=='fourtech_admin_test') throw new RuntimeException('STOP: wrong selected database.');
        $engines=$db->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('stock_receipts','stock_receipt_items')")->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (['stock_receipts','stock_receipt_items'] as $table) if (strtoupper((string)($engines[$table]??''))!=='INNODB') throw new RuntimeException('STOP: missing InnoDB table '.$table);
        $actor=(int)$db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
        $service=new S(new R($db));
        $options=$service->options();
        if ($actor<1 || !$options['warehouses'] || !$options['variants']) throw new RuntimeException('STOP: need an existing user, warehouse and eligible variant. Add sample data through local Admin.');
        $input=['warehouse_id'=>(int)$options['warehouses'][0]['id'],'supplier_id'=>isset($options['suppliers'][0])?(int)$options['suppliers'][0]['id']:null,'reference'=>'TEST-PN-'.bin2hex(random_bytes(8)), 'items'=>[['variant_id'=>(int)$options['variants'][0]['id'],'quantity'=>2,'unit_cost'=>'1234567.89']]];
        $start=$passed;
        $db->beginTransaction();
        try {
            $id=$service->save($input,$actor);
            $row=$service->find($id);
            check($id>0 && $row!==null && $row['status']==='draft' && count($row['items'])===1,'DB create header and line');
            check((int)$row['created_by']===$actor && (int)$row['items'][0]['created_by']===$actor && $row['approved_by']===null && $row['approved_at']===null,'DB audit and no approval');
            check((string)$row['total_cost']==='2469135.78','DB exact decimal total');
            $list=$service->listing($row['public_id'],999,10);
            check($list['total']===1 && $list['page']===1 && (int)$list['receipts'][0]['id']===$id,'DB search and pagination');
            check($service->listing($row['public_id'].'%')['total']===0,'DB literal LIKE wildcard');
            $input['items'][0]['quantity']=3;
            $service->save($input,$actor,$id);
            $row=$service->find($id);
            check(count($row['items'])===1 && (int)$row['items'][0]['quantity']===3 && (string)$row['total_cost']==='3703703.67','DB update draft and total');
            $history=$db->prepare('SELECT COUNT(*) FROM stock_receipt_items WHERE receipt_id=:id AND deleted_at IS NOT NULL');
            $history->execute(['id'=>$id]);
            check((int)$history->fetchColumn()===1,'DB old draft line soft deleted');
            $bad=$input; $bad['items'][0]['variant_id']=PHP_INT_MAX;
            rejects(fn()=>$service->save($bad,$actor,$id),'DB reject unavailable variant');
            check((int)$service->find($id)['items'][0]['quantity']===3,'DB failed update preserves draft');
            // This status mutation is solely a test fixture, rolled back with the test transaction.
            $stmt=$db->prepare("UPDATE stock_receipts SET status='submitted' WHERE id=:id"); $stmt->execute(['id'=>$id]);
            rejects(fn()=>$service->save($input,$actor,$id),'DB reject editing submitted receipt');
        } finally { if ($db->inTransaction()) $db->rollBack(); }
        check($service->find($id)===null,'DB rollback removed test receipt');
        $stmt=$db->prepare('SELECT COUNT(*) FROM stock_receipt_items WHERE receipt_id=:id'); $stmt->execute(['id'=>$id]);
        check((int)$stmt->fetchColumn()===0,'DB rollback removed test lines');
        echo 'PASS '.($passed-$start)." TASK 24 STOCK RECEIPT DB CHECKS (local transaction rolled back; ID sequence may advance)\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR,($e instanceof PDOException?'FAIL: database operation failed (SQLSTATE '.$e->getCode().')':$e->getMessage()).PHP_EOL);
    exit(1);
}
