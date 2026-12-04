<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Services\Admin\StockReceiptAdminService;
use App\Services\Admin\RbacAdminService as Rules;

/** Local draft receipts only. The dispatcher supplies the authenticated actor. */
final class StockReceiptAdminController
{
    public function __construct(private StockReceiptAdminService $service, private string $root) {}
    private function render(array $data, int $status = 200): void
    {
        http_response_code($status);
        require $this->root . '/resources/views/admin/stock-receipts/index.php';
    }
    private static function token(string $action, int $id, int $actorId): string
    {
        $_SESSION['task24_receipt_secret'] ??= bin2hex(random_bytes(32));
        return hash_hmac('sha256', $action.':'.$id.':'.$actorId, $_SESSION['task24_receipt_secret']);
    }
    public function dispatch(string $path, string $method, array $actor): void
    {
        $id = 0;
        if ($path === '/admin/stock-receipts' && $method === 'GET') $action = 'list';
        elseif ($path === '/admin/stock-receipts' && $method === 'POST') $action = 'store';
        elseif ($path === '/admin/stock-receipts/create' && $method === 'GET') $action = 'create';
        elseif (preg_match('~^/admin/stock-receipts/([1-9][0-9]*)(?:/(edit|update))?$~D', $path, $m)) {
            $id = filter_var($m[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($id === false) { http_response_code(404); return; }
            $action = $m[2] ?? 'detail';
            if ($method !== ($action === 'update' ? 'POST' : 'GET')) { http_response_code(405); return; }
        } else { http_response_code(404); return; }
        $actorId = filter_var($actor['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $canWrite = Rules::allowed($actor, Rules::WRITE);
        // Purchase costs are sensitive: only local Admins until a dedicated permission is agreed.
        if (!$actorId || ($actor['role'] ?? '') !== Rules::ADMIN || !Rules::allowed($actor, Rules::READ)
            || (!in_array($action, ['list','detail'], true) && !$canWrite)) {
            http_response_code(403); echo 'Không đủ quyền.'; return;
        }
        if ($action === 'list') {
            try {
                $q = $_GET['q'] ?? '';
                if (!is_string($q)) throw new \InvalidArgumentException('Từ khóa không hợp lệ.');
                $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
                $listing = $this->service->listing($q, $page);
            } catch (\InvalidArgumentException $e) { http_response_code(422); echo htmlspecialchars($e->getMessage(), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); return; }
            $success = $_SESSION['task24_receipt_success'] ?? '';
            unset($_SESSION['task24_receipt_success']);
            $this->render(compact('action','listing','canWrite','success')); return;
        }
        if ($action === 'detail') {
            $receipt = $this->service->find($id);
            if ($receipt === null) { http_response_code(404); echo 'Không tìm thấy phiếu nhập.'; return; }
            $success = $_SESSION['task24_receipt_success'] ?? '';
            unset($_SESSION['task24_receipt_success']);
            $this->render(compact('action','receipt','canWrite','success')); return;
        }
        $token = self::token($id === 0 ? 'store' : 'update', $id, $actorId);
        $old = ['warehouse_id'=>'','supplier_id'=>'','reference'=>'','items'=>[['variant_id'=>'','quantity'=>'1','unit_cost'=>'']]];
        $error = ''; $status = 200;
        if ($method === 'POST') {
            $submitted = $_POST['receipt_token'] ?? null;
            if (!is_string($submitted) || !hash_equals($token, $submitted)) { http_response_code(403); echo 'CSRF không hợp lệ.'; return; }
            // Preserve invalid scalar fields safely; validation receives the original inputs.
            $input = array_intersect_key($_POST, array_flip(['warehouse_id','supplier_id','reference','items']));
            $old = array_replace($old, $input);
            try {
                $saved = $this->service->save($input, $actorId, $id);
                unset($_SESSION['task24_receipt_secret']);
                $_SESSION['task24_receipt_success'] = 'Đã lưu phiếu nhập nháp. Chưa cộng tồn kho.';
                header('Location: /admin/stock-receipts/'.$saved, true, 303); return;
            } catch (\OutOfBoundsException $e) { http_response_code(404); echo 'Không tìm thấy phiếu nhập.'; return; }
            catch (\InvalidArgumentException $e) { $status = 422; $error = $e->getMessage(); }
            catch (\PDOException $e) { $status = 500; $error = 'Không lưu được phiếu nhập.'; error_log('[RECEIPT] SQLSTATE: '.$e->getCode()); }
        } elseif ($id !== 0) {
            $old = $this->service->find($id);
            if ($old === null) { http_response_code(404); echo 'Không tìm thấy phiếu nhập.'; return; }
            if ($old['status'] !== 'draft') { http_response_code(409); echo 'Chỉ được sửa phiếu nháp.'; return; }
        }
        $options = $this->service->options();
        $action = 'form';
        $this->render(compact('action','id','old','token','error','options','canWrite'), $status);
    }
}
