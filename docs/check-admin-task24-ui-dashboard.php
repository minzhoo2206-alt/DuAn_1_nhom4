<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
define('FOURTECH_ADMIN_CORE_LOCAL', true);
require_once dirname(__DIR__).'/app/Services/Admin/OrderAdminService.php';
function render(?array $data, array $nav = [], bool $preview = true): string {
    if ($data !== null) $dashboard = $data;
    $_SESSION = ['task17_nav'=>$nav, 'task17_csrf'=>'test'];
    $isPreview = $preview; $brandModuleEnabled = $userModuleEnabled = true;
    ob_start(); require dirname(__DIR__).'/resources/views/admin/dashboard.php'; return (string)ob_get_clean();
}
function check(bool $ok,string $label): void {
    static $n=0; if (!$ok) { fwrite(STDERR,"FAIL $label\n"); exit(1); } ++$n; echo "[OK] $label\n"; $GLOBALS['passed']=$n;
}
function mainHtml(string $html): string { return substr($html, strpos($html,'<main')); }
$stats=['Sản phẩm chưa xóa'=>'102','Danh mục chưa xóa'=>'20','Thương hiệu chưa xóa'=>'11','Tài khoản chưa xóa'=>'5','Đơn hàng mẫu'=>'10','Chờ xác nhận'=>'1','Giao thành công'=>'2','COD đơn mẫu đã giao'=>'22.050.000 ₫'];
$fixture=['stats'=>$stats,'orders'=>[['id'=>7,'checkout_key'=>'demo<&','status'=>'delivered','cod_total'=>'9999999999999.99','created_at'=>'2026-12-04 10:00:00']],'canOrders'=>true];
$nav=['task17.catalog.read'=>true,'local.stock_receipts.read'=>true,'task18.orders.manage'=>true,'task17.users.manage'=>true];
$html=mainHtml(render($fixture,$nav));
foreach ($stats as $label=>$value) check(str_contains($html,$label)&&str_contains($html,$value),'stat '.$label);
foreach (['products','warehouses','stock-receipts','orders'] as $path) check(str_contains($html,'href="/admin/'.$path.'"'),'quick link '.$path);
check(str_contains($html,'width:10.00%'),'pending 10 percent');
check(str_contains($html,'width:20.00%'),'delivered 20 percent');
check(str_contains($html,'width:70.00%')&&str_contains($html,'7/10'),'other 70 percent');
check(str_contains($html,'không phải doanh thu thật'),'COD disclaimer');
check(str_contains($html,'ft-dash-status ft-dash-green'),'delivered badge');
check(str_contains($html,'demo&lt;&amp;'),'order escaped');
check(str_contains($html,'9.999.999.999.999,99 ₫'),'exact order decimal');
check(str_contains($html,'href="/admin/orders/7"'),'detail link');
$staff=$fixture; $staff['canOrders']=false; unset($staff['stats']['Tài khoản chưa xóa']);
$html=mainHtml(render($staff,['task17.catalog.read'=>true]));
foreach (['/admin/stock-receipts','/admin/orders','Đơn hàng mẫu gần đây','22.050.000','Cơ cấu trạng thái đơn mẫu'] as $v) check(!str_contains($html,$v),'staff hides '.$v);
$empty=$fixture; $empty['orders']=[]; foreach (['Đơn hàng mẫu','Chờ xác nhận','Giao thành công'] as $k) $empty['stats'][$k]='0';
$html=mainHtml(render($empty,$nav));
check(str_contains($html,'Chưa có đơn hàng mẫu để thống kê.'),'zero aggregate');
check(str_contains($html,'Chưa có đơn hàng mẫu.</td>'),'empty table');
$bad=$fixture; $bad['stats']['Chờ xác nhận']='11';
check(str_contains(mainHtml(render($bad,$nav)),'Chưa đủ số liệu hợp lệ'),'inconsistent aggregate');
$bad=$fixture; unset($bad['stats']['Giao thành công']);
check(str_contains(mainHtml(render($bad,$nav)),'Chưa đủ số liệu hợp lệ'),'missing aggregate');
$bad=$fixture; $bad['stats']['Chờ xác nhận']='-1';
check(str_contains(mainHtml(render($bad,$nav)),'Chưa đủ số liệu hợp lệ'),'negative aggregate');
$bad=$fixture; $bad['orders'][0]['status']='<script>alert(1)</script>';
$html=mainHtml(render($bad,$nav)); check(str_contains($html,'&lt;script&gt;alert(1)&lt;/script&gt;')&&!str_contains($html,'<script>alert(1)</script>'),'unknown status escaped');
$offline=mainHtml(render(null,[],false));
check(str_contains($offline,'Chưa kết nối thống kê MySQL.'),'offline label');
check(!str_contains($offline,'Thao tác nhanh')&&!str_contains($offline,'Đơn hàng mẫu gần đây'),'offline no quick actions or orders');
if (in_array('--fixture',$argv,true)) file_put_contents(sys_get_temp_dir().'/fourtech-dashboard-fixture.html',str_replace('<script src="https://cdn.tailwindcss.com"></script>','',render($fixture,$nav)));
echo 'PASS '.$GLOBALS['passed']." TASK 24 ADMIN DASHBOARD CHECKS (offline only)\n";
