<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\Store\CartRepository;
use App\Services\Store\CartService;
use DomainException;

final class CartController extends StoreController
{
    private function service(): CartService
    {
        return new CartService(new CartRepository());
    }

    public function index(Request $request, Response $response, array $params = []): void
    {
        $userId = $this->user($response);
        if ($userId === null) {
            return;
        }

        $this->view($response, 'cart/index', $this->service()->list($userId));
    }

    public function add(Request $request, Response $response, array $params = []): void
    {
        $userId = $this->user($response);
        if ($userId === null || !$this->csrf($response)) {
            return;
        }

        try {
            $variantId = $this->positiveId('variant_id');
            $quantity = $this->quantity('quantity', false);
            $this->service()->add($userId, $variantId, $quantity);
            $this->redirect('/cart');
        } catch (DomainException $exception) {
            $this->cartError($response, $userId, $exception);
        }
    }

    public function update(Request $request, Response $response, array $params = []): void
    {
        $userId = $this->user($response);
        if ($userId === null || !$this->csrf($response)) {
            return;
        }

        try {
            $variantId = $this->positiveId('variant_id');
            $quantity = $this->quantity('quantity', true);
            $this->service()->set($userId, $variantId, $quantity);
            $this->redirect('/cart');
        } catch (DomainException $exception) {
            $this->cartError($response, $userId, $exception);
        }
    }

    /**
     * Chỉ cho phép ID nguyên dương ở dạng thập phân chuẩn; không ép kiểu dữ liệu bẩn.
     */
    private function positiveId(string $field): int
    {
        $raw = $this->post($field);
        if (preg_match('/\A[1-9][0-9]*\z/D', $raw) !== 1) {
            throw new DomainException('Phiên bản điện thoại không hợp lệ.');
        }

        $id = filter_var($raw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($id === false) {
            throw new DomainException('Phiên bản điện thoại không hợp lệ.');
        }

        return $id;
    }

    /**
     * Add: 1..5; Update: 0..5 (0 = xóa khỏi giỏ).
     */
    private function quantity(string $field, bool $allowZero): int
    {
        $raw = $this->post($field);
        $pattern = $allowZero ? '/\A[0-5]\z/D' : '/\A[1-5]\z/D';
        if (preg_match($pattern, $raw) !== 1) {
            throw new DomainException(
                $allowZero ? 'Số lượng hợp lệ từ 0 đến 5.' : 'Mỗi lần chỉ thêm từ 1 đến 5 sản phẩm.'
            );
        }

        return (int) $raw;
    }

    private function cartError(Response $response, int $userId, DomainException $exception): void
    {
        $data = $this->service()->list($userId);
        $data['error'] = $exception->getMessage();
        $this->view($response, 'cart/index', $data, 422);
    }
}
