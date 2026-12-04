<?php
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$action = $data['action'];
$pageTitle = $action === 'list' ? 'Quản lý kho hàng' : ($data['id'] === 0 ? 'Thêm kho hàng' : 'Chỉnh sửa kho hàng');
$isPreview = $brandModuleEnabled = $userModuleEnabled = true;
ob_start();
?>
<div class="space-y-4">
<p class="text-sm text-slate-600">Quản lý mã, tên và địa chỉ kho. Chưa thực hiện nhập hàng, điều chỉnh tồn kho hoặc xóa mềm.</p>
<?php if ($action === 'list'): $list = $data['listing']; ?>
    <?php if ($data['success'] !== ''): ?><p class="rounded bg-green-100 p-3 text-green-800" role="status"><?= $e($data['success']) ?></p><?php endif; ?>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="get" action="/admin/warehouses" class="flex flex-wrap items-center gap-2">
            <label for="warehouse-q">Tìm kiếm</label><input id="warehouse-q" name="q" maxlength="200" value="<?= $e($list['q']) ?>" placeholder="Mã, tên hoặc địa chỉ" class="rounded border p-2">
            <button class="rounded bg-slate-800 px-4 py-2 text-white">Tìm</button><a href="/admin/warehouses" class="p-2 underline">Xóa lọc</a>
        </form>
        <?php if ($data['canWrite']): ?><a href="/admin/warehouses/create" class="rounded bg-blue-600 px-4 py-2 text-white">+ Thêm kho hàng</a><?php endif; ?>
    </div>
    <div class="overflow-x-auto rounded-lg border bg-white"><table class="w-full text-left text-sm">
        <thead class="bg-slate-100"><tr><th class="p-3">ID</th><th class="p-3">Mã</th><th class="p-3">Tên kho hàng</th><th class="p-3">Địa chỉ</th><th class="p-3">Cập nhật (UTC)</th><th class="p-3">Thao tác</th></tr></thead><tbody>
        <?php if (!$list['warehouses']): ?><tr><td colspan="6" class="p-6 text-center text-slate-500">Không có kho hàng phù hợp.</td></tr><?php endif; ?>
        <?php foreach ($list['warehouses'] as $row): ?><tr class="border-t"><td class="p-3"><?= $e($row['id']) ?></td><td class="p-3 font-medium"><?= $e($row['code']) ?></td><td class="p-3"><?= $e($row['name']) ?></td><td class="p-3"><?= $e($row['address']) ?></td><td class="p-3"><?= $e($row['updated_at']) ?></td><td class="p-3"><?php if ($data['canWrite']): ?><a class="text-blue-700 underline" href="/admin/warehouses/<?= $e($row['id']) ?>/edit">Sửa</a><?php else: ?>Chỉ xem<?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <div class="flex flex-wrap items-center gap-3 text-sm"><span><?= $e($list['total']) ?> kho hàng · Trang <?= $e($list['page']) ?>/<?= $e($list['total_pages']) ?></span>
    <?php foreach (['Trước' => $list['page'] - 1, 'Sau' => $list['page'] + 1] as $label => $target): if ($target >= 1 && $target <= $list['total_pages']): ?><a class="rounded border bg-white px-3 py-2" href="/admin/warehouses?<?= $e(http_build_query(['q'=>$list['q'], 'page'=>$target])) ?>"><?= $e($label) ?></a><?php endif; endforeach; ?></div>
<?php else: ?>
    <?php if ($data['error'] !== ''): ?><p class="rounded bg-red-100 p-3 text-red-800" role="alert"><?= $e($data['error']) ?></p><?php endif; ?>
    <form method="post" action="<?= $data['id'] === 0 ? '/admin/warehouses' : '/admin/warehouses/' . $e($data['id']) . '/update' ?>" class="max-w-xl space-y-4 rounded-lg border bg-white p-5">
        <input type="hidden" name="warehouse_token" value="<?= $e($data['token']) ?>">
        <div><label for="code" class="block font-medium">Mã kho hàng</label><input id="code" name="code" maxlength="40" required value="<?= $e($data['old']['code']) ?>" placeholder="KHO-001" class="w-full rounded border p-2"></div>
        <div><label for="name" class="block font-medium">Tên kho hàng</label><input id="name" name="name" maxlength="150" required value="<?= $e($data['old']['name']) ?>" class="w-full rounded border p-2"></div>
        <div><label for="address" class="block font-medium">Địa chỉ kho</label><input id="address" name="address" maxlength="255" required value="<?= $e($data['old']['address']) ?>" class="w-full rounded border p-2"></div>
        <button class="rounded bg-blue-600 px-4 py-2 text-white">Lưu kho hàng</button><a href="/admin/warehouses" class="ml-3 underline">Quay lại</a>
    </form>
<?php endif; ?>
</div>
<?php $content = ob_get_clean(); require dirname(__DIR__) . '/layout.php'; ?>
