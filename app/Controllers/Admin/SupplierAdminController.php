<?php

declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Services\Admin\SupplierAdminService;
use App\Services\Admin\RbacAdminService as Rules;

/** Local adapter only: actor is resolved by the existing authenticated dispatcher. */
final class SupplierAdminController
{
    public function __construct(private SupplierAdminService $service, private string $root) {}

    private function render(array $data, int $status = 200): void
    {
        http_response_code($status);
        require $this->root . '/resources/views/admin/suppliers/index.php';
    }

    private static function token(string $action, int $id): string
    {
        $_SESSION['task24_supplier_secret'] ??= bin2hex(random_bytes(32));
        return hash_hmac('sha256', $action . ':' . $id, $_SESSION['task24_supplier_secret']);
    }

    public function dispatch(string $path, string $method, array $actor): void
    {
        $id = 0;
        if ($path === '/admin/suppliers' && $method === 'GET') $action = 'list';
        elseif ($path === '/admin/suppliers' && $method === 'POST') $action = 'store';
        elseif ($path === '/admin/suppliers/create' && $method === 'GET') $action = 'create';
        elseif (preg_match('~^/admin/suppliers/([1-9][0-9]*)/(edit|update)$~D', $path, $m)) {
            $id = filter_var($m[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) { http_response_code(404); return; }
            $action = $m[2];
            if ($method !== ($action === 'edit' ? 'GET' : 'POST')) { http_response_code(405); return; }
        } else { http_response_code(404); return; }

        $canRead = Rules::allowed($actor, Rules::READ);
        $canWrite = Rules::allowed($actor, Rules::WRITE);
        $actorId = filter_var($actor['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$actorId || !$canRead || ($action !== 'list' && !$canWrite)) {
            http_response_code(403); echo 'Không đủ quyền.'; return;
        }
        if ($action === 'list') {
            $q = $_GET['q'] ?? '';
            $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
            try {
                if (!is_string($q)) throw new \InvalidArgumentException('Từ khóa không hợp lệ.');
                $listing = $this->service->listing($q, $page);
            } catch (\InvalidArgumentException $e) {
                http_response_code(422); echo htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); return;
            }
            $success = $_SESSION['task24_supplier_success'] ?? '';
            unset($_SESSION['task24_supplier_success']);
            $this->render(compact('action', 'listing', 'canWrite', 'success'));
            return;
        }
        $operation = $id === 0 ? 'store' : 'update';
        $token = self::token($operation, $id);
        $old = ['code' => '', 'name' => ''];
        $error = '';
        $status = 200;
        if ($method === 'POST') {
            $submitted = $_POST['supplier_token'] ?? null;
            if (!is_string($submitted) || !hash_equals($token, $submitted)) { http_response_code(403); echo 'CSRF không hợp lệ.'; return; }
            foreach (['code', 'name'] as $key) $old[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
            try {
                $this->service->save($old, $actorId, $id);
                unset($_SESSION['task24_supplier_secret']);
                $_SESSION['task24_supplier_success'] = 'Đã lưu nhà cung cấp.';
                header('Location: /admin/suppliers', true, 303); return;
            } catch (\OutOfBoundsException $e) { http_response_code(404); echo 'Không tìm thấy nhà cung cấp.'; return; }
            catch (\InvalidArgumentException $e) { $status = 422; $error = $e->getMessage(); }
            catch (\PDOException $e) { $status = 500; $error = 'Không lưu được nhà cung cấp.'; error_log('[SUPPLIER] SQLSTATE: ' . $e->getCode()); }
        } elseif ($id !== 0) {
            $old = $this->service->find($id);
            if ($old === null) { http_response_code(404); echo 'Không tìm thấy nhà cung cấp.'; return; }
        }
        $action = 'form';
        $this->render(compact('action', 'id', 'old', 'error', 'token', 'canWrite'), $status);
    }
}
