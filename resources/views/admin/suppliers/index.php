<?php
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$action = $data['action'];
$pageTitle = $action === 'list' ? 'Quản lý nhà cung cấp' : ($data['id'] === 0 ? 'Thêm nhà cung cấp' : 'Chỉnh sửa nhà cung cấp');
$isPreview = $brandModuleEnabled = $userModuleEnabled = true;
ob_start();
?>
<div class="space-y-4">
<p class="text-sm text-slate-600">Quản lý mã và tên nhà cung cấp. Liên hệ mã hóa và xóa mềm chưa được mở ở bước này.</p>
<?php if ($action === 'list'): $list = $data['listing']; ?>
    <?php if ($data['success'] !== ''): ?><p class="rounded bg-green-100 p-3 text-green-800" role="status"><?= $e($data['success']) ?></p><?php endif; ?>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="get" action="/admin/suppliers" class="flex flex-wrap items-center gap-2">
            <label for="supplier-q">Tìm kiếm</label><input id="supplier-q" name="q" maxlength="200" value="<?= $e($list['q']) ?>" placeholder="Mã hoặc tên" class="rounded border p-2">
            <button class="rounded bg-slate-800 px-4 py-2 text-white">Tìm</button><a href="/admin/suppliers" class="p-2 underline">Xóa lọc</a>
        </form>
        <?php if ($data['canWrite']): ?><a href="/admin/suppliers/create" class="rounded bg-blue-600 px-4 py-2 text-white">+ Thêm nhà cung cấp</a><?php endif; ?>
    </div>
    <div class="overflow-x-auto rounded-lg border bg-white"><table class="w-full text-left text-sm">
        <thead class="bg-slate-100"><tr><th class="p-3">ID</th><th class="p-3">Mã</th><th class="p-3">Tên nhà cung cấp</th><th class="p-3">Cập nhật (UTC)</th><th class="p-3">Thao tác</th></tr></thead><tbody>
        <?php if (!$list['suppliers']): ?><tr><td colspan="5" class="p-6 text-center text-slate-500">Không có nhà cung cấp phù hợp.</td></tr><?php endif; ?>
        <?php foreach ($list['suppliers'] as $row): ?><tr class="border-t"><td class="p-3"><?= $e($row['id']) ?></td><td class="p-3 font-medium"><?= $e($row['code']) ?></td><td class="p-3"><?= $e($row['name']) ?></td><td class="p-3"><?= $e($row['updated_at']) ?></td><td class="p-3"><?php if ($data['canWrite']): ?><a class="text-blue-700 underline" href="/admin/suppliers/<?= $e($row['id']) ?>/edit">Sửa</a><?php else: ?>Chỉ xem<?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <div class="flex flex-wrap items-center gap-3 text-sm"><span><?= $e($list['total']) ?> nhà cung cấp · Trang <?= $e($list['page']) ?>/<?= $e($list['total_pages']) ?></span>
    <?php foreach (['Trước' => $list['page'] - 1, 'Sau' => $list['page'] + 1] as $label => $target): if ($target >= 1 && $target <= $list['total_pages']): ?><a class="rounded border bg-white px-3 py-2" href="/admin/suppliers?<?= $e(http_build_query(['q'=>$list['q'], 'page'=>$target])) ?>"><?= $e($label) ?></a><?php endif; endforeach; ?></div>
<?php else: ?>
    <?php if ($data['error'] !== ''): ?><p class="rounded bg-red-100 p-3 text-red-800" role="alert"><?= $e($data['error']) ?></p><?php endif; ?>
    <form method="post" action="<?= $data['id'] === 0 ? '/admin/suppliers' : '/admin/suppliers/' . $e($data['id']) . '/update' ?>" class="max-w-xl space-y-4 rounded-lg border bg-white p-5">
        <input type="hidden" name="supplier_token" value="<?= $e($data['token']) ?>">
        <div><label for="code" class="block font-medium">Mã nhà cung cấp</label><input id="code" name="code" maxlength="50" required value="<?= $e($data['old']['code']) ?>" placeholder="NCC-001" class="w-full rounded border p-2"></div>
        <div><label for="name" class="block font-medium">Tên nhà cung cấp</label><input id="name" name="name" maxlength="200" required value="<?= $e($data['old']['name']) ?>" class="w-full rounded border p-2"></div>
        <button class="rounded bg-blue-600 px-4 py-2 text-white">Lưu nhà cung cấp</button><a href="/admin/suppliers" class="ml-3 underline">Quay lại</a>
    </form>
<?php endif; ?>
</div>
<?php $content = ob_get_clean(); require dirname(__DIR__) . '/layout.php'; ?>
