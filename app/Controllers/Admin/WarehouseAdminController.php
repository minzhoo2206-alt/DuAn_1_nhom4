<?php

declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Services\Admin\WarehouseAdminService;
use App\Services\Admin\RbacAdminService as Rules;

/** Local adapter only: actor is resolved by the existing authenticated dispatcher. */
final class WarehouseAdminController
{
    public function __construct(private WarehouseAdminService $service, private string $root) {}

    private function render(array $data, int $status = 200): void
    {
        http_response_code($status);
        require $this->root . '/resources/views/admin/warehouses/index.php';
    }

    private static function token(string $action, int $id): string
    {
        $_SESSION['task24_warehouse_secret'] ??= bin2hex(random_bytes(32));
        return hash_hmac('sha256', $action . ':' . $id, $_SESSION['task24_warehouse_secret']);
    }

    public function dispatch(string $path, string $method, array $actor): void
    {
        $id = 0;
        if ($path === '/admin/warehouses' && $method === 'GET') $action = 'list';
        elseif ($path === '/admin/warehouses' && $method === 'POST') $action = 'store';
        elseif ($path === '/admin/warehouses/create' && $method === 'GET') $action = 'create';
        elseif (preg_match('~^/admin/warehouses/([1-9][0-9]*)/(edit|update)$~D', $path, $m)) {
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
            $success = $_SESSION['task24_warehouse_success'] ?? '';
            unset($_SESSION['task24_warehouse_success']);
            $this->render(compact('action', 'listing', 'canWrite', 'success'));
            return;
        }
        $operation = $id === 0 ? 'store' : 'update';
        $token = self::token($operation, $id);
        $old = ['code' => '', 'name' => '', 'address' => ''];
        $error = '';
        $status = 200;
        if ($method === 'POST') {
            $submitted = $_POST['warehouse_token'] ?? null;
            if (!is_string($submitted) || !hash_equals($token, $submitted)) { http_response_code(403); echo 'CSRF không hợp lệ.'; return; }
            foreach (['code', 'name', 'address'] as $key) $old[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
            try {
                $this->service->save($old, $actorId, $id);
                unset($_SESSION['task24_warehouse_secret']);
                $_SESSION['task24_warehouse_success'] = 'Đã lưu kho hàng.';
                header('Location: /admin/warehouses', true, 303); return;
            } catch (\OutOfBoundsException $e) { http_response_code(404); echo 'Không tìm thấy kho hàng.'; return; }
            catch (\InvalidArgumentException $e) { $status = 422; $error = $e->getMessage(); }
            catch (\PDOException $e) { $status = 500; $error = 'Không lưu được kho hàng.'; error_log('[WAREHOUSE] SQLSTATE: ' . $e->getCode()); }
        } elseif ($id !== 0) {
            $old = $this->service->find($id);
            if ($old === null) { http_response_code(404); echo 'Không tìm thấy kho hàng.'; return; }
        }
        $action = 'form';
        $this->render(compact('action', 'id', 'old', 'error', 'token', 'canWrite'), $status);
    }
}
