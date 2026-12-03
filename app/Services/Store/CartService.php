<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Store\Cart;
use App\Models\Store\CartItem;
use App\Repositories\Store\CartRepository;
use DomainException;
use InvalidArgumentException;

/** Service N3 giu nguyen contract list/add/set voi Controller da co. */
final class CartService
{
    public function __construct(private CartRepository $carts) {}

    /** @return array{items: array, total_cents: int, total: string} */
    public function list(int $userId): array
    {
        self::checkUser($userId);
        $rows = $this->carts->forUser($userId);
        try {
            $cart = Cart::fromDatabaseRows($userId, $rows);
        } catch (InvalidArgumentException $e) {
            throw new DomainException('Du lieu gio hang trong database khong hop le.', 0, $e);
        }
        $sum = 0;
        foreach ($rows as &$row) {
            $quantity = $cart->quantityOf((int) $row['variant_id']);
            $unit = Money::cents((string) $row['unit_price']);
            $row['quantity'] = $quantity;
            $row['unit_cents'] = $unit;
            $row['line_cents'] = $unit * $quantity;
            $row['in_stock'] = (int) $row['in_stock'];
            $sum += $row['line_cents'];
        }
        unset($row);
        return ['items' => $rows, 'total_cents' => $sum, 'total' => Money::decimal($sum)];
    }

    public function add(int $userId, int $variantId, int $amount): void
    {
        self::checkUser($userId);
        // Repository giu user row lock, doc + cong + ghi trong cung transaction.
        // Khong goi quantity() -> save() rieng le (de tranh lost-update).
        $this->carts->addQuantity($userId, $variantId, $amount);
    }

    public function set(int $userId, int $variantId, int $quantity): void
    {
        self::checkUser($userId);
        try {
            $validated = (new Cart($userId))->setQuantity($variantId, $quantity);
            $quantity = $validated->quantityOf($variantId);
        } catch (InvalidArgumentException $e) {
            throw new DomainException('So luong hop le tu 0 den ' . CartItem::MAX_QUANTITY . '.', 0, $e);
        }

        // Repository kiem tra lai active variant va ton kho trong transaction.
        $this->carts->save($userId, $variantId, $quantity);
    }

    private static function checkUser(int $userId): void
    {
        if ($userId < 1) {
            throw new DomainException('Vui long dang nhap lai.');
        }
    }
}
