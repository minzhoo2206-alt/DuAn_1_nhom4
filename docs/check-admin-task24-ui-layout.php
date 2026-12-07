<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
define('FOURTECH_ADMIN_CORE_LOCAL', true);
function renderLayout(array $nav, string $title = 'Quản lý nhập hàng', bool $preview = true): string {
    $_SESSION = ['task17_nav' => $nav, 'task17_csrf' => 'test<&"'];
    $pageTitle = $title; $isPreview = $preview;
    $brandModuleEnabled = $userModuleEnabled = true;
    $content = '<section id="fixture-content">Nội dung kiểm thử</section>';
    ob_start(); require dirname(__DIR__) . '/resources/views/admin/layout.php';
    return (string) ob_get_clean();
}
$n = 0;
function check(bool $ok, string $label): void {
    global $n; if (!$ok) { fwrite(STDERR, "FAIL $label\n"); exit(1); }
    ++$n; echo "[OK] $label\n";
}
$admin = ['task17.catalog.read'=>true, 'local.stock_receipts.read'=>true, 'task17.users.manage'=>true, 'task17.rbac.manage'=>true, 'task18.orders.manage'=>true];
$html = renderLayout($admin);
foreach (['/admin','/admin/products','/admin/categories','/admin/brands','/admin/suppliers','/admin/warehouses','/admin/stock-receipts','/admin/users','/admin/rbac','/admin/orders'] as $path) {
    check(str_contains($html, 'href="'.$path.'"'), 'admin navigation '.$path);
}
check((bool)preg_match('~href="/admin/stock-receipts" class="[^"\n]*bg-blue-600~', $html), 'active receipt link');
check(str_contains($html, 'method="post" action="/admin/logout"'), 'POST logout unchanged');
check(str_contains($html, 'name="rbac_token" value="test&lt;&amp;&quot;"'), 'logout token escaped');
check(str_contains($html, 'id="fixture-content"'), 'content slot unchanged');
check(str_contains($html, 'aria-label="Điều hướng quản trị"'), 'navigation accessibility');
check(str_contains($html, '@media (max-width: 767px)'), 'responsive rule');
check(str_contains($html, ':focus-visible'), 'keyboard focus rule');
check(str_contains($html, 'ft-group'), 'grouped navigation');
$staff = renderLayout(['task17.catalog.read'=>true]);
foreach (['/admin/stock-receipts','/admin/users','/admin/rbac','/admin/orders'] as $path) {
    check(!str_contains($staff, 'href="'.$path.'"'), 'no unauthorized link '.$path);
}
foreach (['/admin/suppliers','/admin/warehouses'] as $path) {
    check(str_contains($staff, 'href="'.$path.'"'), 'catalog reader link '.$path);
}
$none = renderLayout([]);
foreach (['/admin/suppliers','/admin/warehouses','/admin/stock-receipts'] as $path) {
    check(!str_contains($none, 'href="'.$path.'"'), 'no permission link '.$path);
}
$escaped = renderLayout([], '<script>alert(1)</script>');
check(!str_contains($escaped,'<script>alert(1)</script>') && str_contains($escaped,'&lt;script&gt;'), 'escaped page title');
$nonPreview = renderLayout($admin, 'Tổng quan', false);
check(!str_contains($nonPreview,'cdn.tailwindcss.com'), 'no CDN added to non-preview');
check(!str_contains($nonPreview,'action="/admin/logout"'), 'non-preview logout unchanged');
echo "PASS $n TASK 24 ADMIN LAYOUT CHECKS (offline only)\n";
