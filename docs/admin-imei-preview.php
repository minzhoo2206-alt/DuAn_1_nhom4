<?php
declare(strict_types=1);
// Standalone local-only preview. Never expose through production routing.
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:8003' || ($_SERVER['REQUEST_URI'] ?? '') !== '/') {
    http_response_code(404); exit('Not found');
}
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
require __DIR__.'/../app/Services/Admin/DeviceIdentityValidationService.php';
use App\Services\Admin\DeviceIdentityValidationService as S;
function h(string $v): string { return htmlspecialchars($v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
$method=$_SERVER['REQUEST_METHOD']??'';
if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST'); http_response_code(405); exit('Method not allowed'); }
$input=''; $result=null;
if ($method==='POST') {
    if (($_SERVER['HTTP_ORIGIN']??'') !== 'http://127.0.0.1:8003') { http_response_code(403); exit('Invalid origin'); }
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>400000) { http_response_code(413); exit('Too large'); }
    $raw=$_POST['devices']??null;
    $result=S::inspect($raw);
    if (is_string($raw) && strlen($raw)<=S::MAX_INPUT_BYTES) $input=$raw;
    if (!$result['ok']) http_response_code(422);
}
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>FOURTECH | Kiểm tra IMEI</title>
<style>
*{box-sizing:border-box}body{margin:0;font:15px/1.6 system-ui,sans-serif;color:#182437;background:#f2f5f9}header{background:#142237;color:#fff;padding:18px 5vw;font-weight:700;letter-spacing:.03em}main{max-width:1040px;margin:32px auto;padding:0 20px}h1{font-size:26px;line-height:1.2;margin:0 0 10px}h2{font-size:18px;margin:0 0 12px}.muted{color:#52647b}.panel{background:#fff;border:1px solid #dbe3ed;border-radius:12px;padding:22px;margin-top:20px}.notice{border-left:4px solid #b7791f;background:#fff9ed;padding:12px 16px;margin:18px 0}textarea{width:100%;min-height:190px;border:1px solid #9cacc0;border-radius:8px;padding:14px;font:14px/1.6 ui-monospace,monospace;resize:vertical}button,.btn{display:inline-block;border:0;border-radius:8px;background:#195cbb;color:#fff;padding:10px 18px;font:inherit;text-decoration:none;cursor:pointer}.btn{background:#e7edf4;color:#24364d}button:focus-visible,a:focus-visible,textarea:focus-visible{outline:3px solid #397ed6;outline-offset:2px}.actions{display:flex;gap:10px;margin-top:12px}.table{overflow-x:auto}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:10px;border-bottom:1px solid #e1e7ef;white-space:nowrap}th{background:#f1f5fa}code{font-family:ui-monospace,monospace}.error{color:#a32323}.ok{color:#126343}li{margin:5px 0}footer{padding:20px 0;color:#52647b}
</style></head><body><header>FOURTECH / ADMIN LAB</header><main>
<p class="muted">Kho hàng / Thiết bị / Task 24.6.4</p><h1>Kiểm tra Serial và IMEI</h1><p class="muted">Chuẩn bị danh sách thiết bị trước khi nhập kho.</p>
<div class="notice"><strong>Bản xem thử local — không lưu dữ liệu.</strong> Chỉ dùng mã giả lập. Không tra cứu IMEI trong MySQL, không xác thực nguồn gốc thiết bị, không duyệt phiếu và không cộng tồn.</div>
<section class="panel"><h2>1. Danh sách thiết bị</h2><p>Mỗi dòng là một điện thoại: <code>SERIAL,IMEI1[,IMEI2]</code>. Tối đa 500 dòng thiết bị, không cần dòng tiêu đề.</p>
<p class="muted">Ví dụ giả lập:<br><code>DEMO-001,000000000000018</code><br><code>DEMO-002,000000000000026,000000000000034</code></p>
<form method="post" action="/" autocomplete="off"><label for="devices"><strong>Nhập danh sách</strong></label><textarea id="devices" name="devices" required spellcheck="false" placeholder="DEMO-001,000000000000018"><?=h($input)?></textarea><div class="actions"><button type="submit">Kiểm tra danh sách</button><a class="btn" href="/">Xóa nội dung</a></div></form></section>
<?php if ($result!==null): ?><section class="panel" aria-live="polite"><h2>2. Kết quả kiểm tra</h2>
<?php if ($result['ok']): ?><p class="ok"><strong>Hợp lệ về định dạng: <?= $result['device_count'] ?> thiết bị · <?= $result['imei_count'] ?> IMEI.</strong></p><div class="table"><table><thead><tr><th>Dòng</th><th>Serial</th><th>IMEI 1</th><th>IMEI 2</th></tr></thead><tbody><?php foreach($result['devices'] as $d): ?><tr><td><?= $d['line'] ?></td><td><?= h($d['serial']) ?></td><td><?= h($d['imeis'][0]['imei']) ?></td><td><?= h($d['imeis'][1]['imei']??'—') ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?><p class="error"><strong>Danh sách chưa hợp lệ. Không có thiết bị nào được chấp nhận.</strong></p><ul><?php foreach($result['errors'] as $e): ?><li><?= $e['line'] ? 'Dòng '.$e['line'].': ' : '' ?><?=h($e['message'])?></li><?php endforeach; ?></ul><?php endif; ?></section><?php endif; ?>
<footer>Quy tắc tạm thời: mỗi máy 1 Serial và 1–2 IMEI; Serial không phân biệt hoa/thường khi kiểm tra trùng trong danh sách. Chưa phải nghiệp vụ chính thức.</footer></main></body></html>
