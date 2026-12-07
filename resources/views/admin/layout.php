<?php
$pageTitle = $pageTitle ?? 'Admin';
$isPreview = $isPreview ?? false;
$rbacNav = $isPreview ? ($_SESSION['task17_nav'] ?? null) : null;

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | FOURTECH</title>
    <?php if ($isPreview): ?>
        <script src="https://cdn.tailwindcss.com"></script>
    <?php endif; ?>
    <style>
        /* FOURTECH Admin presentation only; independent of Core and database. */
        .ft-admin { margin: 0; background: #f1f5f9; color: #172033; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; line-height: 1.5; }
        .ft-shell { min-height: 100vh; display: grid; grid-template-columns: 252px minmax(0, 1fr); align-items: start; }
        .ft-sidebar { box-sizing: border-box; position: sticky; top: 0; height: 100vh; overflow-y: auto; padding: 24px 16px; background: #101c30; color: #fff; }
        .ft-brand { display: flex; gap: 12px; align-items: center; margin-bottom: 28px; }
        .ft-brand-mark { display: grid; place-items: center; width: 40px; height: 40px; flex: 0 0 40px; border-radius: 12px; background: #2563eb; color: white; font-size: 18px; font-weight: 800; }
        .ft-brand h1 { margin: 0; color: #fff; font-size: 19px; letter-spacing: .04em; line-height: 1.3; }
        .ft-brand p { margin: 3px 0 0; color: #a8b6ca; font-size: 11px; letter-spacing: .12em; }
        .ft-nav { display: grid; gap: 4px; }
        .ft-nav .ft-group { margin: 14px 10px 4px; color: #a8b6ca; font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .ft-nav > a, .ft-nav > span { display: block; padding: 10px 12px; border-radius: 8px; font-size: 14px; text-decoration: none; line-height: 1.45; }
        .ft-nav > a { color: #dce6f5; }
        .ft-nav > a:hover { color: #fff; background: #22334e; }
        .ft-nav > a.bg-blue-600 { color: #fff; background: #2563eb; font-weight: 650; }
        .ft-nav > span[aria-disabled="true"] { color: #96a6bd; cursor: default; }
        .ft-workspace { min-width: 0; }
        .ft-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; padding: 20px clamp(16px, 3vw, 32px); background: white; border-bottom: 1px solid #dce4ef; }
        .ft-header h2 { margin: 0; font-size: clamp(19px, 2vw, 24px); font-weight: 700; overflow-wrap: anywhere; }
        .ft-eyebrow { margin: 0 0 4px; font-size: 11px; color: #52647b; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .ft-header button { cursor: pointer; color: #273c58; background: white; border: 1px solid #cbd5e1; border-radius: 8px; padding: 9px 14px; font-size: 14px; }
        .ft-header button:hover { background: #f1f5f9; }
        .ft-main { min-width: 0; max-width: 1600px; padding: clamp(16px, 3vw, 32px); box-sizing: border-box; margin-inline: auto; overflow-wrap: anywhere; }
        .ft-main .overflow-x-auto { max-width: 100%; overflow-x: auto; }
        .ft-main table { border-collapse: collapse; }
        .ft-main th { font-weight: 650; color: #334155; }
        .ft-main tbody tr:hover { background-color: #f8fafc; }
        .ft-main input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), .ft-main select, .ft-main textarea { max-width: 100%; box-sizing: border-box; border-radius: 8px; }
        .ft-main button:not([disabled]), .ft-main a { cursor: pointer; }
        .ft-admin :focus-visible { outline: 2px solid #2563eb; outline-offset: 3px; }
        .ft-sidebar :focus-visible { outline-color: #93c5fd; }
        @media (max-width: 767px) {
            .ft-shell { grid-template-columns: minmax(0, 1fr); }
            .ft-sidebar { position: static; height: auto; padding: 16px; }
            .ft-brand { margin-bottom: 12px; }
            .ft-nav { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .ft-nav .ft-group { grid-column: 1 / -1; margin-top: 10px; }
            .ft-nav > a, .ft-nav > span { overflow-wrap: anywhere; }
        }
    </style>
</head>
<body class="ft-admin bg-slate-100 text-slate-900">
    <div class="ft-shell min-h-screen">
        <aside class="ft-sidebar">
            <div class="ft-brand">
                <span class="ft-brand-mark" aria-hidden="true">F</span>
                <div><h1>FOURTECH</h1><p>ADMIN PANEL</p></div>
            </div>
            <nav class="ft-nav" aria-label="Điều hướng quản trị">
                <p class="ft-group">Tổng quan &amp; danh mục</p>
                <?php foreach ([['/admin','Tổng quan',['Tổng quan']], ['/admin/products','Sản phẩm',['Quản lý sản phẩm','Thêm sản phẩm','Chỉnh sửa sản phẩm']], ['/admin/categories','Danh mục',['Quản lý danh mục','Thêm danh mục','Chỉnh sửa danh mục']]] as [$url,$label,$titles]): ?>
                    <a href="<?= $url ?>" class="block rounded-lg p-3 <?= in_array($pageTitle, $titles, true) ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></a>
                <?php endforeach; ?>
                <?php if (!empty($brandModuleEnabled)): ?>
                    <a href="/admin/brands" class="block rounded-lg p-3 <?= in_array($pageTitle, ['Quản lý thương hiệu','Thêm thương hiệu','Chỉnh sửa thương hiệu'], true) ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' ?>">Thương hiệu</a>
                <?php else: ?>
                    <span class="block rounded-lg p-3 text-slate-400" aria-disabled="true">Thương hiệu</span>
                <?php endif; ?>
                <?php if (defined('FOURTECH_ADMIN_CORE_LOCAL') && FOURTECH_ADMIN_CORE_LOCAL === true && (!empty($rbacNav['task17.catalog.read']) || !empty($rbacNav['local.stock_receipts.read']))): ?><p class="ft-group">Kho &amp; nhập hàng</p><?php endif; ?>
                <?php if (defined('FOURTECH_ADMIN_CORE_LOCAL') && FOURTECH_ADMIN_CORE_LOCAL === true && !empty($rbacNav['task17.catalog.read'])): ?>
                    <a href="/admin/suppliers" class="block rounded-lg p-3 <?= in_array($pageTitle, ['Quản lý nhà cung cấp','Thêm nhà cung cấp','Chỉnh sửa nhà cung cấp'], true) ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' ?>">Nhà cung cấp</a>
                <?php endif; ?>
                <?php if (defined('FOURTECH_ADMIN_CORE_LOCAL') && FOURTECH_ADMIN_CORE_LOCAL === true && !empty($rbacNav['task17.catalog.read'])): ?>
                    <a href="/admin/warehouses" class="block rounded-lg p-3 <?= in_array($pageTitle, ['Quản lý kho hàng','Thêm kho hàng','Chỉnh sửa kho hàng'], true) ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' ?>">Kho hàng</a>
                <?php endif; ?>
                <?php if (defined('FOURTECH_ADMIN_CORE_LOCAL') && FOURTECH_ADMIN_CORE_LOCAL === true && !empty($rbacNav['local.stock_receipts.read'])): ?>
                    <a href="/admin/stock-receipts" class="block rounded-lg p-3 <?= in_array($pageTitle, ['Quản lý nhập hàng','Tạo phiếu nhập','Sửa phiếu nhập','Chi tiết phiếu nhập'], true) ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' ?>">Nhập hàng</a>
                <?php endif; ?>
                <p class="ft-group">Tài khoản &amp; vận hành</p>
                <?php if (!empty($userModuleEnabled) && ($rbacNav === null || !empty($rbacNav['task17.users.manage']))): ?>
                    <a href="/admin/users" class="block rounded-lg p-3 <?= in_array($pageTitle, ['Quản lý tài khoản','Thêm nhân viên','Chỉnh sửa tài khoản','Đặt lại mật khẩu'], true) ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800' ?>">Tài khoản</a>
                <?php else: ?>
                    <span class="block rounded-lg p-3 text-slate-400" aria-disabled="true">Tài khoản</span>
                <?php endif; ?>
                <?php if (!empty($rbacNav['task17.rbac.manage'])): ?><a href="/admin/rbac" class="block rounded-lg p-3 <?= $pageTitle==='Phân quyền RBAC'?'bg-blue-600 text-white':'text-slate-300 hover:bg-slate-800' ?>">Phân quyền</a><?php endif; ?>
                <?php if (!empty($rbacNav['task18.orders.manage'])): ?>
                    <a href="/admin/orders" class="block rounded-lg p-3 <?= in_array($pageTitle,['Quản lý đơn hàng','Chi tiết đơn hàng'],true)?'bg-blue-600 text-white':'text-slate-300 hover:bg-slate-800' ?>">Đơn hàng</a>
                <?php else: ?><span class="block rounded-lg p-3 text-slate-400" aria-disabled="true">Đơn hàng</span><?php endif; ?>
                <?php foreach (!empty($rbacNav['task17.rbac.manage']) ? [] : ['Phân quyền'] as $menu): ?>
                    <span class="block rounded-lg p-3 text-slate-400" aria-disabled="true"><?= htmlspecialchars($menu, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endforeach; ?>
            </nav>
        </aside>
        <div class="ft-workspace min-w-0">
            <header class="ft-header">
                <div><p class="ft-eyebrow">FOURTECH / Quản trị</p><h2><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h2></div>
                <?php if ($rbacNav !== null): ?>
                <form method="post" action="/admin/logout"><input type="hidden" name="rbac_token" value="<?= htmlspecialchars((string)($_SESSION['task17_csrf']??''), ENT_QUOTES, 'UTF-8') ?>"><button class="rounded border px-3 py-2 text-sm">Đăng xuất</button></form>
                <?php else: ?><span class="rounded-full bg-slate-100 px-3 py-2 text-sm">Admin</span><?php endif; ?>
            </header>
            <main class="ft-main">
                <?= $content ?? '' ?>
            </main>
        </div>
    </div>
</body>
</html>
