<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$root=dirname(__DIR__);
foreach(['Repositories/Admin/StockReceiptAdminRepository','Services/Admin/StockReceiptAdminService','Services/Admin/RbacAdminService','Controllers/Admin/StockReceiptAdminController'] as $file) require $root.'/app/'.$file.'.php';
use App\Services\Admin\RbacAdminService as R;
use App\Services\Admin\StockReceiptAdminService;
use App\Repositories\Admin\StockReceiptAdminRepository;
use App\Controllers\Admin\StockReceiptAdminController;
$checks=[];
function check(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException('FAIL '.$label);$checks[]=$label;}
$options=['warehouses'=>[['id'=>1,'code'=>'KHO-001','name'=>'Kho <test>']], 'suppliers'=>[['id'=>2,'code'=>'NCC-001','name'=>'Nhà cung cấp']], 'variants'=>[['id'=>3,'sku'=>'SKU-01','product_name'=>'<script>','ram_gb'=>8,'storage_gb'=>256,'color_name'=>'Đen']]];
// Only the read-only options queries may execute in these controller tests.
$db=new class($options) extends PDO {
    public function __construct(private array $options) {}
    public function query(string $query, ?int $fetchMode=null, mixed ...$fetchModeArgs): PDOStatement|false {
        $key=match(true){str_starts_with($query,'SELECT id,code,name FROM warehouses')=>'warehouses',str_starts_with($query,'SELECT id,code,name FROM suppliers')=>'suppliers',str_starts_with($query,'SELECT v.id,v.sku')=>'variants',default=>throw new RuntimeException('Unexpected query')};
        return new class($this->options[$key]) extends PDOStatement {
            public function __construct(private array $rows) {}
            public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
        };
    }
};
$c=new StockReceiptAdminController(new StockReceiptAdminService(new StockReceiptAdminRepository($db)),$root);
$admin=['id'=>1,'status'=>'active','role'=>R::ADMIN,'permissions'=>[R::READ,R::WRITE]];
$staff=['id'=>2,'status'=>'active','role'=>R::STAFF,'permissions'=>[R::READ,R::WRITE]];
$read=$admin; $read['permissions']=[R::READ];
$customer=['id'=>3,'status'=>'active','role'=>R::CUSTOMER,'permissions'=>[R::READ,R::WRITE]];
$_SESSION=['task17_nav'=>['local.stock_receipts.read'=>true,R::READ=>true]]; $_GET=$_POST=[];
define('FOURTECH_ADMIN_CORE_LOCAL',true);
function request(StockReceiptAdminController $c,string $path,string $method,array $actor):array {http_response_code(200);ob_start();try{$c->dispatch($path,$method,$actor);return [http_response_code(),ob_get_contents()];}finally{ob_end_clean();}}
function view(array $data):string {global $root;ob_start();try{require $root.'/resources/views/admin/stock-receipts/index.php';return ob_get_contents();}finally{ob_end_clean();}}
foreach ([['GET','/admin/stock-receipts',R::READ],['GET','/admin/stock-receipts/1',R::READ],['POST','/admin/stock-receipts',R::WRITE],['GET','/admin/stock-receipts/create',R::WRITE],['GET','/admin/stock-receipts/1/edit',R::WRITE],['POST','/admin/stock-receipts/1/update',R::WRITE]] as [$m,$p,$perm]) check(R::routePermission($p,$m)===$perm,'permission '.$m.' '.$p);
check(request($c,'/admin/stock-receipts','GET',$customer)[0]===403,'deny customer');
check(request($c,'/admin/stock-receipts','GET',$staff)[0]===403,'deny staff cost access');
check(request($c,'/admin/stock-receipts/create','GET',$read)[0]===403,'deny read-only create');
check(request($c,'/admin/stock-receipts','POST',$read)[0]===403,'deny read-only POST');
check(request($c,'/admin/stock-receipts/1/update','GET',$admin)[0]===405,'deny GET mutation');
check(request($c,'/admin/stock-receipts/0/edit','GET',$admin)[0]===404,'deny zero ID');
check(request($c,'/admin/stock-receipts/1/approve','POST',$admin)[0]===404,'no approve route');
check(request($c,'/admin/stock-receipts','POST',$admin)[0]===403,'reject missing CSRF');
[$status,$html]=request($c,'/admin/stock-receipts/create','GET',$admin);
check($status===200 && preg_match('/name="receipt_token" value="([a-f0-9]{64})"/',$html,$m)===1,'form and CSRF');
check(str_contains($html,'href="/admin/stock-receipts"'),'sidebar');
check(str_contains($html,'name="items[0][variant_id]"') && str_contains($html,'receipt-row-template'),'multiple line form');
check(str_contains($html,'&lt;script&gt;') && !str_contains($html,'> <script>'),'escape SKU labels');
$_POST=['receipt_token'=>$m[1],'warehouse_id'=>'1','reference'=>'<img src=x onerror=alert(1)>','items'=>[['variant_id'=>'3','quantity'=>'0','unit_cost'=>'100']]];
check(request($c,'/admin/stock-receipts/1/update','POST',$admin)[0]===403,'action-bound CSRF');
$other=$admin;$other['id']=4;
check(request($c,'/admin/stock-receipts','POST',$other)[0]===403,'actor-bound CSRF');
[$status,$html]=request($c,'/admin/stock-receipts','POST',$admin);
check($status===422,'reject invalid quantity');
check(str_contains($html,'&lt;img src=x onerror=alert(1)&gt;')&&!str_contains($html,'<img src=x onerror=alert(1)>'),'escape invalid input');
$_POST['items']=['invalid', ['variant_id'=>['bad'],'quantity'=>['bad'],'unit_cost'=>['bad']]];
check(request($c,'/admin/stock-receipts','POST',$admin)[0]===422,'malformed items safe');
$row=['id'=>1,'reference'=>'<script>','warehouse_name'=>'Kho','supplier_name'=>null,'status'=>'draft','total_cost'=>'9999999999999999999.99','public_id'=>'demo','created_at'=>'2026-12-04 10:00:00','items'=>[$options['variants'][0]+['quantity'=>2,'unit_cost'=>'1234.56','line_total'=>'2469.12']]];
$list=['q'=>'','receipts'=>[$row],'total'=>1,'page'=>1,'total_pages'=>1];
$html=view(['action'=>'list','listing'=>$list,'canWrite'=>false]);
check(!str_contains($html,'/admin/stock-receipts/create')&&!str_contains($html,'/admin/stock-receipts/1/edit'),'read-only list');
check(str_contains($html,'9.999.999.999.999.999.999,99 đ'),'exact decimal formatting');
$html=view(['action'=>'detail','receipt'=>$row,'canWrite'=>true]);
check(str_contains($html,'/admin/stock-receipts/1/edit')&&str_contains($html,'2.469,12 đ'),'draft detail and line total');
$row['status']='submitted';$html=view(['action'=>'detail','receipt'=>$row,'canWrite'=>true]);
check(!str_contains($html,'/admin/stock-receipts/1/edit'),'non-draft hides edit');
$routes=new class {public array $registered=[]; public function addRoute($methods,$path,$data):void {foreach((array)$methods as $m)$this->registered[$m.' '.$path]=$data;}};
require $root.'/routes/admin-local.php';
foreach(['GET /admin/stock-receipts','POST /admin/stock-receipts','GET /admin/stock-receipts/create','GET /admin/stock-receipts/{id:[1-9][0-9]*}','GET /admin/stock-receipts/{id:[1-9][0-9]*}/edit','POST /admin/stock-receipts/{id:[1-9][0-9]*}/update'] as $key) check(($routes->registered[$key]['handler']??null)===[\App\Controllers\Admin\LocalCoreAdminController::class,'dispatch'],'register '.$key);
foreach($checks as $label)echo '[OK] '.$label.PHP_EOL;
echo 'PASS '.count($checks).' TASK 24 STOCK RECEIPT UI CHECKS (offline only)'.PHP_EOL;
