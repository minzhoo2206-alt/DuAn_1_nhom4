<?php

declare(strict_types=1);

namespace App\Repositories\Store;

use App\Core\Database;
use DomainException;
use PDO;
use Throwable;

/**
 * N3 - Truy xuat gio hang tu MySQL 59 bang.
 * Giu nguyen 4 phuong thuc cu de CartService/CartController khong bi vo contract.
 * addQuantity() la thao tac cong so luong atomic (lock user + transaction).
 */
final class CartRepository
{
    private const MAX_QUANTITY = 5;

    public function __construct(private ?PDO $db = null)
    {
        $this->db ??= Database::connection();
    }

    /** @return list<array<string,mixed>> */
    public function forUser(int $userId): array
    {
        self::checkIds($userId);
        $statement = $this->db->prepare(<<<'SQL'
SELECT ci.id AS cart_item_id, ci.variant_id, ci.quantity,
       v.sku, co.name AS color_name,
       p.id AS product_id, p.name AS product_name, p.slug,
       pc.storage_gb, pc.ram_gb, pc.vat_rate, pc.vat_applicable,
       CASE WHEN pc.sale_price IS NOT NULL AND pc.sale_price > 0
                 AND (pc.sale_starts_at IS NULL OR pc.sale_starts_at <= UTC_TIMESTAMP(6))
                 AND (pc.sale_ends_at IS NULL OR pc.sale_ends_at >= UTC_TIMESTAMP(6))
            THEN pc.sale_price ELSE pc.list_price END AS unit_price,
       (SELECT COALESCE(SUM(ib.sellable_quantity), 0)
          FROM inventory_balances ib
          JOIN warehouses w ON w.id = ib.warehouse_id AND w.deleted_at IS NULL
         WHERE ib.variant_id = v.id AND ib.deleted_at IS NULL) AS in_stock
FROM carts c
JOIN cart_items ci ON ci.cart_id = c.id AND ci.deleted_at IS NULL
JOIN product_variants v ON v.id = ci.variant_id AND v.is_active = 1 AND v.deleted_at IS NULL
JOIN product_configurations pc ON pc.id = v.configuration_id AND pc.is_active = 1 AND pc.deleted_at IS NULL
JOIN products p ON p.id = pc.product_id AND p.status = 'active' AND p.deleted_at IS NULL
JOIN colors co ON co.id = v.color_id AND co.is_active = 1 AND co.deleted_at IS NULL
JOIN brands b ON b.id = p.brand_id AND b.is_active = 1 AND b.deleted_at IS NULL
JOIN categories cat ON cat.id = p.category_id AND cat.is_active = 1 AND cat.deleted_at IS NULL
WHERE c.user_id = :user_id AND c.deleted_at IS NULL
ORDER BY ci.id ASC
SQL);
        $statement->execute(['user_id' => $userId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string,mixed>|null */
    public function variantForSale(int $variantId): ?array
    {
        if ($variantId < 1) {
            throw new DomainException('Bien the dien thoai khong hop le.');
        }

        $statement = $this->db->prepare(<<<'SQL'
SELECT v.id, pc.list_price,
       CASE WHEN pc.sale_price IS NOT NULL AND pc.sale_price > 0
                 AND (pc.sale_starts_at IS NULL OR pc.sale_starts_at <= UTC_TIMESTAMP(6))
                 AND (pc.sale_ends_at IS NULL OR pc.sale_ends_at >= UTC_TIMESTAMP(6))
            THEN pc.sale_price ELSE pc.list_price END AS unit_price,
       (SELECT COALESCE(SUM(ib.sellable_quantity), 0)
          FROM inventory_balances ib
          JOIN warehouses w ON w.id = ib.warehouse_id AND w.deleted_at IS NULL
         WHERE ib.variant_id = v.id AND ib.deleted_at IS NULL) AS in_stock
FROM product_variants v
JOIN product_configurations pc ON pc.id = v.configuration_id AND pc.is_active = 1 AND pc.deleted_at IS NULL
JOIN products p ON p.id = pc.product_id AND p.status = 'active' AND p.deleted_at IS NULL
JOIN brands b ON b.id = p.brand_id AND b.is_active = 1 AND b.deleted_at IS NULL
JOIN categories cat ON cat.id = p.category_id AND cat.is_active = 1 AND cat.deleted_at IS NULL
JOIN colors c ON c.id = v.color_id AND c.is_active = 1 AND c.deleted_at IS NULL
WHERE v.id = :variant_id AND v.is_active = 1 AND v.deleted_at IS NULL
LIMIT 1
SQL);
        $statement->execute(['variant_id' => $variantId]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function quantity(int $userId, int $variantId): int
    {
        self::checkIds($userId, $variantId);
        $statement = $this->db->prepare(<<<'SQL'
SELECT ci.quantity FROM carts c
JOIN cart_items ci ON ci.cart_id = c.id AND ci.deleted_at IS NULL
WHERE c.user_id = :user_id AND c.deleted_at IS NULL AND ci.variant_id = :variant_id
ORDER BY c.id ASC LIMIT 1
SQL);
        $statement->execute(['user_id' => $userId, 'variant_id' => $variantId]);
        $value = $statement->fetchColumn();
        return $value === false ? 0 : (int) $value;
    }

    /**
     * Gan so luong tuyet doi. Gia va ton kho duoc kiem tra lai TRONG transaction;
     * gio hang khong giu hang, checkout phai kiem tra ton kho lai.
     */
    public function save(int $userId, int $variantId, int $quantity): void
    {
        self::checkIds($userId, $variantId);
        self::checkQuantity($quantity, true);

        $this->db->beginTransaction();
        try {
            $this->lockActiveUser($userId);
            $cartId = $this->lockedCartId($userId);

            if ($quantity > 0) {
                $this->checkForSaleAndStock($variantId, $quantity);
                $cartId ??= $this->createCart($userId);
                $this->upsertItem($cartId, $variantId, $quantity);
            } elseif ($cartId !== null) {
                $statement = $this->db->prepare(<<<'SQL'
UPDATE cart_items SET deleted_at = UTC_TIMESTAMP(6)
WHERE cart_id = :cart_id AND variant_id = :variant_id AND deleted_at IS NULL
SQL);
                $statement->execute(['cart_id' => $cartId, 'variant_id' => $variantId]);
            }

            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Cong so luong tren database trong cung mot transaction.
     * Khong goi quantity() ngoai transaction truoc khi save(), tranh lost-update.
     */
    public function addQuantity(int $userId, int $variantId, int $amount): int
    {
        self::checkIds($userId, $variantId);
        self::checkQuantity($amount, false);

        $this->db->beginTransaction();
        try {
            $this->lockActiveUser($userId);
            $cartId = $this->lockedCartId($userId);
            $current = $cartId === null ? 0 : $this->lockedItemQuantity($cartId, $variantId);
            $next = $current + $amount;
            self::checkQuantity($next, false);
            $this->checkForSaleAndStock($variantId, $next);

            $cartId ??= $this->createCart($userId);
            $this->upsertItem($cartId, $variantId, $next);
            $this->db->commit();
            return $next;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    private function lockActiveUser(int $userId): void
    {
        // Khoa row user de serialise hai request ghi gio hang cua cung user.
        $statement = $this->db->prepare(<<<'SQL'
SELECT id FROM users WHERE id = :user_id AND status = 'active' AND deleted_at IS NULL FOR UPDATE
SQL);
        $statement->execute(['user_id' => $userId]);
        if ($statement->fetchColumn() === false) {
            throw new DomainException('Vui long dang nhap lai.');
        }
    }

    private function lockedCartId(int $userId): ?int
    {
        $statement = $this->db->prepare(<<<'SQL'
SELECT id FROM carts
WHERE user_id = :user_id AND deleted_at IS NULL
ORDER BY id ASC LIMIT 1 FOR UPDATE
SQL);
        $statement->execute(['user_id' => $userId]);
        $value = $statement->fetchColumn();
        return $value === false ? null : (int) $value;
    }

    private function lockedItemQuantity(int $cartId, int $variantId): int
    {
        $statement = $this->db->prepare(<<<'SQL'
SELECT quantity FROM cart_items
WHERE cart_id = :cart_id AND variant_id = :variant_id AND deleted_at IS NULL
LIMIT 1 FOR UPDATE
SQL);
        $statement->execute(['cart_id' => $cartId, 'variant_id' => $variantId]);
        $value = $statement->fetchColumn();
        return $value === false ? 0 : (int) $value;
    }

    private function checkForSaleAndStock(int $variantId, int $needed): void
    {
        $variant = $this->variantForSale($variantId);
        if ($variant === null) {
            throw new DomainException('Phien ban dien thoai khong con mo ban.');
        }
        if ((int) $variant['in_stock'] < $needed) {
            throw new DomainException('Khong du hang. Vui long kiem tra ton kho.');
        }
    }

    private function createCart(int $userId): int
    {
        $statement = $this->db->prepare('INSERT INTO carts(public_id,user_id) VALUES (:public_id,:user_id)');
        $statement->execute(['public_id' => self::uuidV4(), 'user_id' => $userId]);
        return (int) $this->db->lastInsertId();
    }

    private function upsertItem(int $cartId, int $variantId, int $quantity): void
    {
        $statement = $this->db->prepare(<<<'SQL'
INSERT INTO cart_items(cart_id,variant_id,quantity)
VALUES (:cart_id,:variant_id,:quantity)
ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), deleted_at = NULL
SQL);
        $statement->execute(['cart_id' => $cartId, 'variant_id' => $variantId, 'quantity' => $quantity]);
    }

    private static function checkIds(int $userId, ?int $variantId = null): void
    {
        if ($userId < 1 || ($variantId !== null && $variantId < 1)) {
            throw new DomainException('Nguoi dung hoac bien the khong hop le.');
        }
    }

    private static function checkQuantity(int $quantity, bool $allowZero): void
    {
        if ($quantity < ($allowZero ? 0 : 1) || $quantity > self::MAX_QUANTITY) {
            throw new DomainException('So luong chi duoc tu ' . ($allowZero ? '0' : '1') . ' den 5.');
        }
    }

    /** UUID v4 tao doc lap, khong truy cap private method cua UserRepository. */
    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' .
            substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' .
            substr($hex, 20, 12);
    }
}
