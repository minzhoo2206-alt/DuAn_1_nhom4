<?php
declare(strict_types=1);
/** @var array $dashboard */
$pageTitle = 'Tổng quan';
$live = isset($dashboard);
$stats = $dashboard['stats'] ?? ['Sản phẩm'=>'—','Danh mục'=>'—','Thương hiệu'=>'—'];
$orders = $dashboard['orders'] ?? [];
$canOrders = $live && !empty($dashboard['canOrders']);
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$nav = !empty($isPreview) ? ($_SESSION['task17_nav'] ?? []) : [];
$local = $live && !empty($isPreview) && defined('FOURTECH_ADMIN_CORE_LOCAL') && FOURTECH_ADMIN_CORE_LOCAL === true;
$links = [];
if ($local && !empty($nav['task17.catalog.read'])) {
    $links[] = ['/admin/products', 'Sản phẩm', 'Quản lý danh sách điện thoại'];
    $links[] = ['/admin/warehouses', 'Kho hàng', 'Xem danh sách kho'];
}
if ($local && !empty($nav['local.stock_receipts.read'])) $links[] = ['/admin/stock-receipts', 'Nhập hàng', 'Quản lý phiếu nhập'];
if ($local && $canOrders && !empty($nav['task18.orders.manage'])) $links[] = ['/admin/orders', 'Đơn hàng', 'Xem đơn hàng mẫu'];
// Only render aggregates already supplied by the repository, never infer from the latest five orders.
$count = static function ($v): ?int {
    if (!is_int($v) && !is_string($v)) return null;
    $n = filter_var($v, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
    return $n === false ? null : $n;
};
$total = $canOrders ? $count($stats['Đơn hàng mẫu'] ?? null) : null;
$pending = $canOrders ? $count($stats['Chờ xác nhận'] ?? null) : null;
$delivered = $canOrders ? $count($stats['Giao thành công'] ?? null) : null;
$chartValid = $total !== null && $pending !== null && $delivered !== null && $pending <= $total && $delivered <= $total - $pending;
$segments = $chartValid ? [['Chờ xác nhận',$pending,'amber'],['Giao thành công',$delivered,'green'],['Trạng thái khác',$total-$pending-$delivered,'blue']] : [];
$meta = [
    'Sản phẩm chưa xóa'=>['box','blue'], 'Danh mục chưa xóa'=>['grid','violet'], 'Thương hiệu chưa xóa'=>['tag','blue'],
    'Tài khoản chưa xóa'=>['user','violet'], 'Đơn hàng mẫu'=>['cart','blue'], 'Chờ xác nhận'=>['clock','amber'],
    'Giao thành công'=>['check','green'], 'COD đơn mẫu đã giao'=>['wallet','slate'],
];
$icons = [
    'box'=>'<path d="m12 3 9 5-9 5-9-5 9-5Zm-9 5v8l9 5 9-5V8M12 13v8"/>',
    'grid'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    'tag'=>'<path d="M3 3h8l10 10-8 8L3 11V3Z"/><circle cx="7.5" cy="7.5" r=".8"/>',
    'user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
    'cart'=>'<path d="M3 4h2l3 12h11l2-8H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
    'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'check'=>'<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
    'wallet'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M21 10h-6v4h6"/>',
];
$tone = static fn(string $s): string => match ($s) {
    'delivered'=>'green', 'pending_confirmation'=>'amber', 'confirmed','packing','shipped'=>'blue',
    'cancelled','rejected','delivery_failed','expired'=>'red', default=>'slate',
};
// Never use a floating-point conversion for the recent-order display.
$money = static function ($v): string {
    if (!is_string($v) && !is_int($v)) return '—';
    if (!preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', (string)$v, $m)) return '—';
    $whole = ltrim($m[1], '0'); $whole = $whole === '' ? '0' : $whole;
    $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);
    $fraction = str_pad($m[2] ?? '', 2, '0');
    return $whole . ($fraction === '00' ? '' : ',' . $fraction) . ' ₫';
};
ob_start();
?>
<style>
.ft-dashboard { display:grid; gap:20px; }
.ft-dash-hero { background:#101c30; color:#fff; padding:clamp(20px,3vw,30px); border-radius:18px; }
.ft-dash-hero p { margin:6px 0 0; color:#cbd5e1; font-size:14px; }
.ft-dash-hero .ft-kicker { color:#93c5fd; font-size:11px; font-weight:700; letter-spacing:.13em; }
.ft-dash-hero h2 { margin:8px 0; font-size:clamp(21px,2.5vw,28px); font-weight:750; }
.ft-dash-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(215px,100%),1fr)); gap:14px; }
.ft-dash-card,.ft-dash-panel { min-width:0; box-sizing:border-box; border:1px solid #dce4ef; border-radius:14px; background:#fff; padding:18px; box-shadow:0 2px 5px #17203308; }
.ft-dash-stat { display:flex; gap:12px; align-items:flex-start; }
.ft-dash-stat > div { min-width:0; }
.ft-dash-stat p { margin:0; font-size:13px; color:#52647b; }
.ft-dash-stat strong { display:block; color:#172033; font-size:clamp(19px,2vw,25px); margin-top:5px; overflow-wrap:anywhere; font-variant-numeric:tabular-nums; }
.ft-dash-icon { display:grid; place-items:center; flex:0 0 38px; height:38px; border-radius:11px; }
.ft-dash-icon svg { width:20px; height:20px; }
.ft-dash-blue { color:#1d4ed8; background:#dbeafe; }
.ft-dash-violet { color:#6d28d9; background:#ede9fe; }
.ft-dash-green { color:#166534; background:#dcfce7; }
.ft-dash-amber { color:#92400e; background:#fef3c7; }
.ft-dash-red { color:#991b1b; background:#fee2e2; }
.ft-dash-slate { color:#334155; background:#e2e8f0; }
.ft-dash-split { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; }
.ft-dash-panel h3 { font-size:17px; font-weight:700; margin:0 0 6px; }
.ft-dash-muted { color:#52647b; font-size:13px; margin:0 0 14px; }
.ft-dash-links { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(155px,100%),1fr)); gap:10px; }
.ft-dash-links a { display:block; border:1px solid #dce4ef; border-radius:10px; padding:12px; color:#1d4ed8; text-decoration:none; }
.ft-dash-links a:hover { background:#eff6ff; border-color:#93c5fd; }
.ft-dash-links small { display:block; color:#52647b; font-size:12px; margin-top:3px; }
.ft-dash-bars { list-style:none; padding:0; margin:16px 0 0; display:grid; gap:12px; }
.ft-dash-bar-label { display:flex; justify-content:space-between; gap:10px; font-size:13px; margin-bottom:5px; }
.ft-dash-track { height:10px; border-radius:9px; background:#e2e8f0; overflow:hidden; }
.ft-dash-fill { height:100%; display:block; border-radius:9px; }
.ft-dash-fill.ft-dash-amber { background:#d97706; }.ft-dash-fill.ft-dash-green { background:#16a34a; }.ft-dash-fill.ft-dash-blue { background:#2563eb; }
.ft-dash-notice { border:1px solid #bfdbfe; background:#eff6ff; color:#1e40af; border-radius:10px; padding:12px 15px; font-size:13px; margin:0; }
.ft-dash-table { width:100%; min-width:520px; border-collapse:collapse; text-align:left; font-size:13px; }
.ft-dash-table th,.ft-dash-table td { padding:12px; border-bottom:1px solid #e2e8f0; }
.ft-dash-table thead { background:#f1f5f9; }.ft-dash-table a,.ft-dash-more { color:#1d4ed8; }
.ft-dash-status { display:inline-block; border-radius:999px; padding:4px 9px; font-size:12px; font-weight:650; }
.ft-dash-table-head { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:14px; }
@media(max-width:1023px){.ft-dash-split{grid-template-columns:minmax(0,1fr)}}
@media(max-width:480px){.ft-dash-card,.ft-dash-panel{padding:14px}.ft-dashboard{gap:14px}}
</style>
<section class="ft-dashboard" aria-label="Tổng quan cửa hàng">
    <div class="ft-dash-hero">
        <p class="ft-kicker">FOURTECH / ADMIN</p>
        <h2>Tổng quan cửa hàng</h2>
        <p><?= $live ? 'Thống kê trực tiếp từ MySQL local. Chỉ dùng cho kiểm thử.' : 'Chưa kết nối thống kê MySQL.' ?></p>
    </div>
    <div class="ft-dash-grid">
        <?php foreach ($stats as $label=>$value): ?>
            <?php if (!$canOrders && in_array($label,['Đơn hàng mẫu','Chờ xác nhận','Giao thành công','COD đơn mẫu đã giao'],true)) continue; ?>
            <?php [$icon,$color] = $meta[$label] ?? ['grid','slate']; ?>
            <article class="ft-dash-card ft-dash-stat">
                <span class="ft-dash-icon ft-dash-<?= $color ?>" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><?= $icons[$icon] ?></svg></span>
                <div><p><?= $e($label) ?></p><strong><?= $e($value) ?></strong></div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ($links || $canOrders): ?>
    <div class="ft-dash-split">
        <?php if ($links): ?>
        <section class="ft-dash-panel" aria-label="Thao tác nhanh">
            <h3>Thao tác nhanh</h3><p class="ft-dash-muted">Đi tới chức năng theo quyền hiện tại.</p>
            <div class="ft-dash-links">
                <?php foreach ($links as [$href,$label,$description]): ?>
                    <a href="<?= $e($href) ?>"><strong><?= $e($label) ?></strong><small><?= $e($description) ?></small></a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        <?php if ($canOrders): ?>
        <section class="ft-dash-panel" aria-label="Cơ cấu trạng thái đơn mẫu">
            <h3>Trạng thái đơn hàng mẫu</h3>
            <?php if (!$chartValid): ?><p class="ft-dash-muted">Chưa đủ số liệu hợp lệ để hiển thị biểu đồ.</p>
            <?php elseif ($total === 0): ?><p class="ft-dash-muted">Chưa có đơn hàng mẫu để thống kê.</p>
            <?php else: ?>
                <p class="ft-dash-muted">Tổng <?= $total ?> đơn · Không phải đơn hàng thực tế.</p>
                <ul class="ft-dash-bars">
                    <?php foreach ($segments as [$label,$n,$color]): ?>
                        <?php $pct = number_format(100 * ($n / $total), 2, '.', ''); ?>
                        <li><div class="ft-dash-bar-label"><span><?= $e($label) ?></span><strong><?= $n ?>/<?= $total ?></strong></div><div class="ft-dash-track" aria-hidden="true"><span class="ft-dash-fill ft-dash-<?= $color ?>" style="width:<?= $pct ?>%"></span></div></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($canOrders): ?>
    <p class="ft-dash-notice">COD đơn mẫu đã giao chỉ là tổng giá trị mô phỏng, chưa xác nhận thu tiền hoặc đối soát, không phải doanh thu thật.</p>
    <section class="ft-dash-panel">
        <div class="ft-dash-table-head"><h3>Đơn hàng mẫu gần đây</h3><a href="/admin/orders" class="ft-dash-more">Xem tất cả</a></div>
        <div class="overflow-x-auto" style="overflow-x:auto"><table class="ft-dash-table"><thead><tr><th scope="col">Mã đơn</th><th scope="col">Trạng thái</th><th scope="col">COD</th><th scope="col">Ngày tạo</th></tr></thead><tbody>
        <?php foreach ($orders as $order): ?>
            <?php $status = (string)$order['status']; ?>
            <tr><td><a href="/admin/orders/<?= (int)$order['id'] ?>"><?= $e($order['checkout_key']) ?></a></td><td><span class="ft-dash-status ft-dash-<?= $tone($status) ?>"><?= $e(\App\Services\Admin\OrderAdminService::LABELS[$status] ?? $status) ?></span></td><td><?= $e($money($order['cod_total'])) ?></td><td><?= $e($order['created_at']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?><tr><td colspan="4" style="text-align:center">Chưa có đơn hàng mẫu.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <?php endif; ?>
</section>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
