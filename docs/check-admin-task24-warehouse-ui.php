<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$root = dirname(__DIR__);
foreach (['Repositories/Admin/WarehouseAdminRepository','Services/Admin/WarehouseAdminService','Services/Admin/RbacAdminService','Controllers/Admin/WarehouseAdminController'] as $file) require $root.'/app/'.$file.'.php';
use App\Services\Admin\RbacAdminService as R;
use App\Controllers\Admin\WarehouseAdminController;
use App\Services\Admin\WarehouseAdminService;
use App\Repositories\Admin\WarehouseAdminRepository;
$checks = [];
function check(bool $ok, string $label): void { global $checks; if (!$ok) throw new RuntimeException('FAIL '.$label); $checks[] = $label; }
// No database connection: unexpected query must fail the test.
$db = new class extends PDO { public function __construct() {} };
$controller = new WarehouseAdminController(new WarehouseAdminService(new WarehouseAdminRepository($db)), $root);
$admin = ['id'=>1,'role'=>R::ADMIN,'status'=>'active','permissions'=>[R::READ,R::WRITE]];
$staff = ['id'=>2,'role'=>R::STAFF,'status'=>'active','permissions'=>[R::READ]];
$customer = ['id'=>3,'role'=>R::CUSTOMER,'status'=>'active','permissions'=>[R::READ,R::WRITE]];
$_SESSION = ['task17_nav'=>[R::READ=>true]];
$_GET = $_POST = [];
define('FOURTECH_ADMIN_CORE_LOCAL', true);
function request(WarehouseAdminController $c,string $path,string $method,array $actor): array { http_response_code(200); ob_start(); try {$c->dispatch($path,$method,$actor); return [http_response_code(),ob_get_contents()];} finally {ob_end_clean();} }
check(R::routePermission('/admin/warehouses','GET') === R::READ,'list permission');
check(R::routePermission('/admin/warehouses','POST') === R::WRITE,'create permission');
check(R::routePermission('/admin/warehouses/1/edit','GET') === R::WRITE,'edit permission');
check(R::routePermission('/admin/warehouses/1/update','POST') === R::WRITE,'update permission');
check(request($controller,'/admin/warehouses','GET',$customer)[0]===403,'deny customer');
check(request($controller,'/admin/warehouses/create','GET',$staff)[0]===403,'deny read-only form');
check(request($controller,'/admin/warehouses','POST',$staff)[0]===403,'deny read-only POST');
check(request($controller,'/admin/warehouses/1/update','GET',$admin)[0]===405,'deny GET mutation');
check(request($controller,'/admin/warehouses/0/edit','GET',$admin)[0]===404,'deny zero ID');
check(request($controller,'/admin/warehouses','POST',$admin)[0]===403,'reject missing CSRF');
[$status,$html]=request($controller,'/admin/warehouses/create','GET',$admin);
check($status===200 && preg_match('/name="warehouse_token" value="([a-f0-9]{64})"/',$html,$m)===1,'render form and CSRF');
check(str_contains($html,'href="/admin/warehouses"'),'sidebar link');
check(str_contains($html,'name="address"') && str_contains($html,'maxlength="255"'),'address field');
$_POST=['warehouse_token'=>$m[1],'code'=>'A','name'=>'B','address'=>'Can Tho'];
check(request($controller,'/admin/warehouses/1/update','POST',$admin)[0]===403,'reject token from other action');
$_POST=['warehouse_token'=>$m[1],'code'=>'!','name'=>'<script>alert(1)</script>','address'=>'<img src=x onerror=alert(2)>'];
[$status,$html]=request($controller,'/admin/warehouses','POST',$admin);
check($status===422,'invalid input rejected');
check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>alert(1)</script>'),'escape invalid form data');
check(str_contains($html,'&lt;img src=x onerror=alert(2)&gt;') && !str_contains($html,'<img src=x onerror=alert(2)>'),'escape invalid address');
$data=['action'=>'list','listing'=>['q'=>'<script>','total'=>1,'page'=>1,'total_pages'=>2,'warehouses'=>[['id'=>1,'code'=>'A','name'=>'<script>','address'=>'<img src=x onerror=alert(2)>','updated_at'=>'2026-12-04 10:00:00']]],'canWrite'=>false,'success'=>''];
ob_start(); require $root.'/resources/views/admin/warehouses/index.php'; $html=ob_get_clean();
check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'),'escape list data');
check(str_contains($html,'&lt;img src=x onerror=alert(2)&gt;') && !str_contains($html,'<img src=x onerror=alert(2)>'),'escape list address');
check(!str_contains($html,'/admin/warehouses/create')&&!str_contains($html,'/admin/warehouses/1/edit'),'read-only list hides mutation links');
// Verify route registration without invoking any middleware or database.
$routes = new class { public array $registered=[]; public function addRoute($methods,$path,$data):void {foreach ((array)$methods as $method) $this->registered[$method.' '.$path]=$data;} };
require $root.'/routes/admin-local.php';
foreach (['GET /admin/warehouses','POST /admin/warehouses','GET /admin/warehouses/create','GET /admin/warehouses/{id:[1-9][0-9]*}/edit','POST /admin/warehouses/{id:[1-9][0-9]*}/update'] as $key) check(isset($routes->registered[$key]) && $routes->registered[$key]['handler'] === [\App\Controllers\Admin\LocalCoreAdminController::class,'dispatch'],'register '.$key);
foreach ($checks as $label) echo '[OK] '.$label.PHP_EOL;
echo 'PASS '.count($checks).' TASK 24 WAREHOUSE UI CHECKS (offline only)'.PHP_EOL;
