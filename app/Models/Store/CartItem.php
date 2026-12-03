<?php

declare(strict_types=1);

namespace App\Models\Store;

use InvalidArgumentException;

/**
 * Mot dong gio hang: mot bien the dien thoai va so luong.
 * Gia ban khong lay tu form/trinh duyet va khong duoc luu trong Model nay.
 */
final class CartItem
{
    public const MAX_QUANTITY = 5;

    public function __construct(
        private readonly int $variantId,
        private readonly int $quantity,
        private readonly ?int $id = null,
    ) {
        if ($variantId < 1) {
            throw new InvalidArgumentException('ID bien the phai lon hon 0.');
        }
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw new InvalidArgumentException('So luong moi bien the phai tu 1 den 5.');
        }
        if ($id !== null && $id < 1) {
            throw new InvalidArgumentException('ID dong gio hang khong hop le.');
        }
    }

    /** @param array<string, mixed> $row Ket qua PDO (int hoac chuoi so) */
    public static function fromDatabaseRow(array $row): self
    {
        $id = $row['cart_item_id'] ?? $row['id'] ?? null;

        return new self(
            self::positiveInteger($row['variant_id'] ?? null, 'variant_id'),
            self::positiveInteger($row['quantity'] ?? null, 'quantity'),
            $id === null ? null : self::positiveInteger($id, 'cart_item_id'),
        );
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function variantId(): int
    {
        return $this->variantId;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function withQuantity(int $quantity): self
    {
        return new self($this->variantId, $quantity, $this->id);
    }

    /** @return array{id: ?int, variant_id: int, quantity: int} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variantId,
            'quantity' => $this->quantity,
        ];
    }

    private static function positiveInteger(mixed $value, string $field): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1)) {
            throw new InvalidArgumentException("{$field} khong phai so nguyen hop le.");
        }

        $number = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($number === false) {
            throw new InvalidArgumentException("{$field} phai lon hon 0.");
        }

        return (int) $number;
    }
}
