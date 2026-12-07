<?php

declare(strict_types=1);

namespace App\Models\Store;

use InvalidArgumentException;

/**
 * Model nghiep vu gio hang cua mot khach hang.
 * Khong ket noi PDO, khong quyet dinh gia ban hay ton kho.
 * Cac thao tac tra ve gio hang moi de khong thay doi doi tuong ban dau.
 */
final class Cart
{
    /** @var array<int, CartItem> Key la variant_id */
    private readonly array $itemsByVariant;

    /** @param list<CartItem> $items */
    public function __construct(
        private readonly int $userId,
        array $items = [],
        private readonly ?int $id = null,
    ) {
        if ($userId < 1) {
            throw new InvalidArgumentException('Gio hang phai gan voi user hop le.');
        }
        if ($id !== null && $id < 1) {
            throw new InvalidArgumentException('ID gio hang khong hop le.');
        }

        $indexed = [];
        foreach ($items as $item) {
            if (!$item instanceof CartItem) {
                throw new InvalidArgumentException('Danh sach gio hang chi nhan CartItem.');
            }
            $variantId = $item->variantId();
            if (isset($indexed[$variantId])) {
                throw new InvalidArgumentException('Mot bien the khong duoc xuat hien hai lan trong gio hang.');
            }
            $indexed[$variantId] = $item;
        }
        $this->itemsByVariant = $indexed;
    }

    /**
     * @param list<array<string, mixed>> $rows Ket qua CartRepository::forUser()
     */
    public static function fromDatabaseRows(int $userId, array $rows, ?int $cartId = null): self
    {
        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('Du lieu dong gio hang khong hop le.');
            }
            $items[] = CartItem::fromDatabaseRow($row);
        }

        return new self($userId, $items, $cartId);
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    /** @return list<CartItem> */
    public function items(): array
    {
        return array_values($this->itemsByVariant);
    }

    public function isEmpty(): bool
    {
        return $this->itemsByVariant === [];
    }

    public function distinctItemCount(): int
    {
        return count($this->itemsByVariant);
    }

    public function quantityOf(int $variantId): int
    {
        if ($variantId < 1) {
            throw new InvalidArgumentException('ID bien the khong hop le.');
        }
        return ($this->itemsByVariant[$variantId] ?? null)?->quantity() ?? 0;
    }

    public function totalQuantity(): int
    {
        $total = 0;
        foreach ($this->itemsByVariant as $item) {
            $total += $item->quantity();
        }
        return $total;
    }

    /** Them 1..5 san pham, khong vuot qua 5 cho cung bien the. */
    public function add(int $variantId, int $amount): self
    {
        if ($amount < 1 || $amount > CartItem::MAX_QUANTITY) {
            throw new InvalidArgumentException('Moi lan chi them tu 1 den 5 san pham.');
        }

        return $this->setQuantity($variantId, $this->quantityOf($variantId) + $amount);
    }

    /** So luong 0 co nghia la xoa dong gio hang. */
    public function setQuantity(int $variantId, int $quantity): self
    {
        if ($variantId < 1) {
            throw new InvalidArgumentException('ID bien the khong hop le.');
        }
        if ($quantity < 0 || $quantity > CartItem::MAX_QUANTITY) {
            throw new InvalidArgumentException('So luong chi duoc tu 0 den 5.');
        }

        $next = $this->itemsByVariant;
        if ($quantity === 0) {
            unset($next[$variantId]);
        } else {
            $next[$variantId] = isset($next[$variantId])
                ? $next[$variantId]->withQuantity($quantity)
                : new CartItem($variantId, $quantity);
        }

        return new self($this->userId, array_values($next), $this->id);
    }

    public function remove(int $variantId): self
    {
        return $this->setQuantity($variantId, 0);
    }

    /** @return array{id: ?int, user_id: int, items: list<array{id: ?int, variant_id: int, quantity: int}>, total_quantity: int} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->userId,
            'items' => array_map(static fn (CartItem $item): array => $item->toArray(), $this->items()),
            'total_quantity' => $this->totalQuantity(),
        ];
    }
}
