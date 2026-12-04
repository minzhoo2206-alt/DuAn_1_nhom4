<?php
$e = static fn($v): string => htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
$action = $data['action'];
$pageTitle = match($action) {'list'=>'Quản lý nhập hàng','detail'=>'Chi tiết phiếu nhập',default=>$data['id']===0?'Tạo phiếu nhập':'Sửa phiếu nhập'};
$isPreview = $brandModuleEnabled = $userModuleEnabled = true;
$states = ['draft'=>'Phiếu nháp','submitted'=>'Chờ duyệt','approved'=>'Đã duyệt','rejected'=>'Từ chối'];
$money = static function($v): string {
    $s = (string)$v;
    if (!preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $s)) return '—';
    [$whole,$fraction] = array_pad(explode('.', $s, 2), 2, '00');
    $whole = preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', '.', $whole);
    return $whole . (trim($fraction,'0') === '' ? '' : ','.str_pad($fraction,2,'0')) . ' đ';
};
$select = static function(array $options,mixed $selected,callable $label) use($e): void {
    $value = is_scalar($selected)?(string)$selected:'';
    $found = false;
    foreach($options as $option) {
        $match = (string)$option['id'] === $value; $found = $found || $match;
        ?><option value="<?= $e($option['id']) ?>"<?= $match?' selected':'' ?>><?= $e($label($option)) ?></option><?php
    }
    if (!$found && $value !== '') { ?><option value="<?= $e($value) ?>" selected>Không còn hợp lệ (ID <?= $e($value) ?>)</option><?php }
};
$variantLabel = static fn($o) => $o['sku'].' — '.$o['product_name'].' / '.$o['ram_gb'].'GB RAM / '.$o['storage_gb'].'GB / '.$o['color_name'];
ob_start();
?>
<div class="space-y-4">
<p class="rounded bg-amber-50 border border-amber-200 p-3 text-sm text-amber-900">Chỉ lập và sửa phiếu nháp. Chưa duyệt, chưa ghi IMEI, chưa cộng tồn kho.</p>
<?php if (!empty($data['success'])): ?><p role="status" class="rounded bg-green-100 p-3 text-green-800"><?= $e($data['success']) ?></p><?php endif; ?>
<?php if ($action === 'list'): $list=$data['listing']; ?>
<div class="flex flex-wrap gap-3 justify-between items-center">
<form method="get" action="/admin/stock-receipts" class="flex flex-wrap gap-2 items-center"><label for="receipt-q">Tìm kiếm</label><input id="receipt-q" name="q" maxlength="200" value="<?= $e($list['q']) ?>" placeholder="UUID, tham chiếu, kho, nhà cung cấp" class="rounded border p-2"><button class="rounded bg-slate-800 px-4 py-2 text-white">Tìm</button><a class="p-2 underline" href="/admin/stock-receipts">Xóa lọc</a></form>
<?php if ($data['canWrite']): ?><a class="rounded bg-blue-600 px-4 py-2 text-white" href="/admin/stock-receipts/create">+ Tạo phiếu nhập</a><?php endif; ?>
</div>
<div class="overflow-x-auto rounded border bg-white"><table class="w-full text-left text-sm"><thead class="bg-slate-100"><tr><?php foreach(['ID / Tham chiếu','Kho','Nhà cung cấp','Trạng thái','Tổng giá nhập','Thao tác'] as $heading): ?><th class="p-3"><?= $e($heading) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php if (!$list['receipts']): ?><tr><td colspan="6" class="p-6 text-center">Chưa có phiếu nhập phù hợp.</td></tr><?php endif; ?>
<?php foreach($list['receipts'] as $row): ?><tr class="border-t"><td class="p-3">#<?= $e($row['id']) ?> <?= $e($row['reference'] ?? '') ?></td><td class="p-3"><?= $e($row['warehouse_name']) ?></td><td class="p-3"><?= $e($row['supplier_name'] ?? '—') ?></td><td class="p-3"><?= $e($states[$row['status']] ?? $row['status']) ?></td><td class="p-3 font-medium"><?= $e($money($row['total_cost'])) ?></td><td class="p-3"><a class="underline text-blue-700" href="/admin/stock-receipts/<?= $e($row['id']) ?>">Xem</a> <?php if($data['canWrite'] && $row['status']==='draft'): ?><a class="underline text-blue-700" href="/admin/stock-receipts/<?= $e($row['id']) ?>/edit">Sửa</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<div class="flex gap-3 items-center text-sm"><span><?= $e($list['total']) ?> phiếu · Trang <?= $e($list['page']) ?>/<?= $e($list['total_pages']) ?></span><?php foreach(['Trước'=>$list['page']-1,'Sau'=>$list['page']+1] as $label=>$target): if($target>=1 && $target<=$list['total_pages']): ?><a class="rounded border bg-white px-3 py-2" href="/admin/stock-receipts?<?= $e(http_build_query(['q'=>$list['q'],'page'=>$target])) ?>"><?= $e($label) ?></a><?php endif; endforeach; ?></div>
<?php elseif ($action === 'detail'): $r=$data['receipt']; ?>
<div class="rounded border bg-white p-4 space-y-2"><p class="font-semibold">Phiếu #<?= $e($r['id']) ?> · <?= $e($states[$r['status']] ?? $r['status']) ?></p><p>UUID: <?= $e($r['public_id']) ?></p><p>Tham chiếu: <?= $e($r['reference'] ?? '—') ?></p><p>Kho: <?= $e($r['warehouse_name']) ?></p><p>Nhà cung cấp: <?= $e($r['supplier_name'] ?? '—') ?></p><p>Tạo lúc (UTC): <?= $e($r['created_at']) ?></p></div>
<div class="overflow-x-auto rounded border bg-white"><table class="w-full text-left text-sm"><thead class="bg-slate-100"><tr><?php foreach(['SKU / Phiên bản','Số lượng','Giá nhập','Thành tiền'] as $heading): ?><th class="p-3"><?= $e($heading) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach($r['items'] as $line): ?><tr class="border-t"><td class="p-3"><?= $e($variantLabel($line)) ?></td><td class="p-3"><?= $e($line['quantity']) ?></td><td class="p-3"><?= $e($money($line['unit_cost'])) ?></td><td class="p-3"><?= $e($money($line['line_total'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
<p class="text-lg font-bold">Tổng giá nhập: <?= $e($money($r['total_cost'])) ?></p>
<?php if($data['canWrite'] && $r['status']==='draft'): ?><a class="inline-block rounded bg-blue-600 px-4 py-2 text-white" href="/admin/stock-receipts/<?= $e($r['id']) ?>/edit">Sửa phiếu nháp</a><?php endif; ?> <a class="underline" href="/admin/stock-receipts">Quay lại</a>
<?php else: $old=$data['old']; $opts=$data['options']; $rows=is_array($old['items']??null)?array_slice(array_values($old['items']),0,50):[]; if(!$rows) $rows=[[]];
$renderRow = static function($line,$index) use($e,$opts,$select,$variantLabel): void {
    $line=is_array($line)?$line:[];
    ?> <div class="receipt-row grid gap-2 md:grid-cols-4 items-end rounded border p-3"><label class="block">Phiên bản / SKU<select data-field="variant_id" name="items[<?= $e($index) ?>][variant_id]" required class="block w-full rounded border p-2"><option value="">Chọn SKU</option><?php $select($opts['variants'],$line['variant_id']??'', $variantLabel); ?></select></label><label>Số lượng<input data-field="quantity" name="items[<?= $e($index) ?>][quantity]" type="number" min="1" max="10000" step="1" required value="<?= $e($line['quantity']??'1') ?>" class="block w-full rounded border p-2"></label><label>Giá nhập (đ)<input data-field="unit_cost" name="items[<?= $e($index) ?>][unit_cost]" inputmode="decimal" maxlength="16" required value="<?= $e($line['unit_cost']??'') ?>" class="block w-full rounded border p-2"></label><button type="button" class="remove-row rounded border px-3 py-2 text-red-700">Bỏ dòng</button></div><?php
}; ?>
<?php if($data['error']!==''): ?><p role="alert" class="rounded bg-red-100 p-3 text-red-800"><?= $e($data['error']) ?></p><?php endif; ?>
<?php if(!$opts['warehouses'] || !$opts['variants']): ?><p class="rounded bg-red-50 p-3">Cần có ít nhất một kho và một SKU hợp lệ trước khi lập phiếu.</p><?php endif; ?>
<form method="post" action="<?= $data['id']===0?'/admin/stock-receipts':'/admin/stock-receipts/'.$e($data['id']).'/update' ?>" class="space-y-4 rounded border bg-white p-4" id="receipt-form">
<input type="hidden" name="receipt_token" value="<?= $e($data['token']) ?>">
<div class="grid gap-3 md:grid-cols-3"><label>Kho<select name="warehouse_id" required class="block w-full rounded border p-2"><option value="">Chọn kho</option><?php $select($opts['warehouses'],$old['warehouse_id']??'',static fn($o)=>$o['code'].' — '.$o['name']); ?></select></label><label>Nhà cung cấp (không bắt buộc)<select name="supplier_id" class="block w-full rounded border p-2"><option value="">Không chọn</option><?php $select($opts['suppliers'],$old['supplier_id']??'',static fn($o)=>$o['code'].' — '.$o['name']); ?></select></label><label>Tham chiếu<input name="reference" maxlength="100" value="<?= $e($old['reference']??'') ?>" class="block w-full rounded border p-2"></label></div>
<h3 class="font-semibold">Chi tiết phiếu (tối đa 50 dòng, không trùng SKU)</h3><div id="receipt-rows" class="space-y-2"><?php foreach($rows as $index=>$line) $renderRow($line,$index); ?></div>
<template id="receipt-row-template"><?php $renderRow([],0); ?></template>
<button type="button" id="receipt-add" class="rounded border px-4 py-2">+ Thêm dòng</button><p class="text-sm">Tổng chính xác được tính từ MySQL sau khi lưu, không dùng số thực JavaScript để tính tiền.</p>
<button class="rounded bg-blue-600 px-4 py-2 text-white"<?= (!$opts['warehouses']||!$opts['variants'])?' disabled':'' ?>>Lưu phiếu nháp</button> <a class="underline" href="/admin/stock-receipts">Quay lại</a>
</form>
<script>
(()=>{const rows=document.getElementById('receipt-rows'), add=document.getElementById('receipt-add'), template=document.getElementById('receipt-row-template');
function sync(){const list=[...rows.querySelectorAll('.receipt-row')]; list.forEach((row,i)=>{row.querySelectorAll('[data-field]').forEach(el=>el.name=`items[${i}][${el.dataset.field}]`); row.querySelector('.remove-row').disabled=list.length===1;});add.disabled=list.length>=50;}
add.addEventListener('click',()=>{if(rows.children.length<50){rows.append(template.content.cloneNode(true));sync();}});rows.addEventListener('click',e=>{if(e.target.matches('.remove-row')&&rows.children.length>1){e.target.closest('.receipt-row').remove();sync();}});sync();})();
</script>
<?php endif; ?>
</div>
<?php $content=ob_get_clean(); require dirname(__DIR__).'/layout.php'; ?>
