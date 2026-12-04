<?php

declare(strict_types=1);

namespace App\Repositories\Store;

use App\Core\Database;
use App\Models\Store\Order;
use App\Models\Store\OrderItem;
use App\Services\Store\CryptoService;
use App\Services\Store\Money;
use DomainException;
use PDO;
use Throwable;

/**
 * FOURTECH N4 - Don hang va giu ton kho (schema 59 bang).
 *
 * GIOI HAN CHU Y:
 * - Checkout signature cu CHI HO TRO giao hang co dia chi. KHONG map don
 *   'nhan tai cua hang' vao gia/phi van chuyen hay address gia.
 * - Phi van chuyen CHUA THOA THUAN: shipping_fee=0/cod_total=items_total la
 *   gia tri TAM TINH, KHONG phai mien phi ship, KHONG duoc coi la COD cuoi.
 * - Khong tu dong chay cron: can Minh/Dang noi job goi expirePending().
 * - Chua kiem thu MySQL that. Chua duoc phep goi la production-ready.
 */
final class OrderRepository
{
    private const MAX_PER_VARIANT = 5;
    private const MAX_MONEY_CENTS = 999999999999999; // DECIMAL(15,2)

    public function __construct(private ?PDO $db = null)
    {
        $this->db ??= Database::connection();
    }

    /**
     * Contract giu nguyen voi CheckoutService hien tai.
     * @return array{id:int,reused:bool}
     */
    public function checkout(
        int $userId,
        string $key,
        string $name,
        string $phone,
        string $address,
        CryptoService $crypto
    ): array {
        $name = trim($name);
        $phone = trim($phone);
        $address = trim($address);
        self::validateCheckout($userId, $key, $name, $phone, $address);

        // Hash request duoc tao tu du lieu da chuan hoa, khong co PII trong response.
        // Idempotency key duoc cap tu session va UNIQUE o database.
        $payload = json_encode(['store-delivery-v1', $userId, $name, $phone, $address], JSON_THROW_ON_ERROR);
        $requestHash = hash('sha256', $payload, true); // BINARY(32), raw bytes

        $this->db->beginTransaction();
        try {
            $this->lockCustomer($userId);

            $statement = $this->db->prepare(<<<'SQL'
SELECT id, user_id, request_hash FROM orders
WHERE checkout_key = :checkout_key LIMIT 1 FOR UPDATE
SQL);
            $statement->execute(['checkout_key' => $key]);
            $existing = $statement->fetch(PDO::FETCH_ASSOC);
            if ($existing !== false) {
                if ((int) $existing['user_id'] !== $userId ||
                    !hash_equals((string) $existing['request_hash'], $requestHash)) {
                    throw new DomainException('Ma checkout da su dung cho yeu cau khac.');
                }
                $this->db->commit();
                return ['id' => (int) $existing['id'], 'reused' => true];
            }

            $cartId = $this->activeCartId($userId);
            if ($cartId === null) {
                throw new DomainException('Gio hang dang trong.');
            }
            $items = $this->lockedCartItems($cartId);
            if ($items === []) {
                throw new DomainException('Gio hang trong hoac co san pham ngung ban.');
            }
            $sum = 0;
            $includedTax = 0;
            foreach ($items as &$item) {
                $qty = (int) $item['quantity'];
                if ($qty < 1 || $qty > self::MAX_PER_VARIANT) {
                    throw new DomainException('Moi bien the chi duoc dat tu 1 den 5 chiec.');
                }
                $unit = Money::cents((string) $item['unit_price']);
                if ($unit < 1) {
                    throw new DomainException('Gia dien thoai khong hop le.');
                }
                $line = $unit * $qty;
                $sum += $line;
                if ($sum > self::MAX_MONEY_CENTS) {
                    throw new DomainException('Tong tien vuot gioi han luu tru.');
                }
                $lineTax = Money::includedTaxCents(
                    $line,
                    (string) $item['vat_rate'],
                    (bool) $item['vat_applicable']
                );
                if ($lineTax < 0 || $lineTax > $line) {
                    throw new DomainException('VAT khong hop le.');
                }
                $includedTax += $lineTax;
                $item['unit_cents'] = $unit;
                $item['line_cents'] = $line;
                $item['tax_cents'] = $lineTax;
            }
            unset($item);

            // Chua thoa thuan phi ship; tuyet doi KHONG ghi agreed_at.
            $statement = $this->db->prepare(<<<'SQL'
INSERT INTO orders (
    public_id, user_id, checkout_key, request_hash, status,
    items_total, tax_total, shipping_fee, cod_total, currency,
    recipient_name_ciphertext, phone_ciphertext, address_ciphertext,
    reservation_expires_at
) VALUES (
    :public_id, :user_id, :checkout_key, :request_hash, 'pending_confirmation',
    :items_total, :tax_total, 0.00, :cod_total, 'VND',
    :name_ciphertext, :phone_ciphertext, :address_ciphertext,
    DATE_ADD(UTC_TIMESTAMP(6), INTERVAL 24 HOUR)
)
SQL);
            $statement->execute([
                'public_id' => self::uuidV4(),
                'user_id' => $userId,
                'checkout_key' => $key,
                'request_hash' => $requestHash,
                'items_total' => Money::decimal($sum),
                'tax_total' => Money::decimal($includedTax),
                'cod_total' => Money::decimal($sum),
                'name_ciphertext' => $crypto->encrypt($name),
                'phone_ciphertext' => $crypto->encrypt($phone),
                'address_ciphertext' => $crypto->encrypt($address),
            ]);
            $orderId = (int) $this->db->lastInsertId();
            if ($orderId < 1) {
                throw new DomainException('Khong the tao don hang.');
            }

            foreach ($items as $item) {
                $orderItemId = $this->insertOrderItem($orderId, $item);
                $this->reserveInventory(
                    $orderId,
                    $orderItemId,
                    (int) $item['variant_id'],
                    (int) $item['quantity']
                );
            }

            $statement = $this->db->prepare(<<<'SQL'
INSERT INTO order_status_history (order_id, to_status, reason)
VALUES (:order_id, 'pending_confirmation', 'awaiting_staff_confirmation')
SQL);
            $statement->execute(['order_id' => $orderId]);

            // Sau khi don va cac reservation da duoc tao: xoa mem item gio.
            $statement = $this->db->prepare(<<<'SQL'
UPDATE cart_items SET deleted_at = UTC_TIMESTAMP(6)
WHERE cart_id = :cart_id AND deleted_at IS NULL
SQL);
            $statement->execute(['cart_id' => $cartId]);

            $this->db->commit();
            return ['id' => $orderId, 'reused' => false];
        } catch (Throwable $error) {
            $this->rollbackIfNeeded();
            throw $error;
        }
    }

    /** @return list<array<string,mixed>> */
    public function forUser(int $userId): array
    {
        self::positiveId($userId);
        $statement = $this->db->prepare(<<<'SQL'
SELECT id, public_id, user_id, status, items_total, tax_total,
       shipping_fee, cod_total, reservation_expires_at, created_at
FROM orders WHERE user_id = :user_id AND deleted_at IS NULL
ORDER BY id DESC LIMIT 100
SQL);
        $statement->execute(['user_id' => $userId]);
        $result = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[] = Order::fromDatabaseRow($row)->toSummaryArray()
                + ['created_at' => $row['created_at']];
        }
        return $result;
    }

    /** @return array<string,mixed>|null */
    public function detail(int $userId, int $orderId): ?array
    {
        self::positiveId($userId);
        self::positiveId($orderId);
        $statement = $this->db->prepare(<<<'SQL'
SELECT id, public_id, user_id, status, items_total, tax_total,
       shipping_fee, cod_total, reservation_expires_at, created_at,
       recipient_name_ciphertext, phone_ciphertext, address_ciphertext
FROM orders
WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL LIMIT 1
SQL);
        $statement->execute(['id' => $orderId, 'user_id' => $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $result = Order::fromDatabaseRow($row)->toSummaryArray()
            + [
                'created_at' => $row['created_at'],
                'recipient_name_ciphertext' => $row['recipient_name_ciphertext'],
                'phone_ciphertext' => $row['phone_ciphertext'],
                'address_ciphertext' => $row['address_ciphertext'],
            ];

        $statement = $this->db->prepare(<<<'SQL'
SELECT id, order_id, variant_id, product_name, sku, color_name,
       storage_gb, ram_gb, quantity, unit_price, vat_rate,
       vat_applicable, line_tax, line_total, warranty_months, warranty_terms
FROM order_items WHERE order_id = :order_id AND deleted_at IS NULL
ORDER BY id ASC
SQL);
        $statement->execute(['order_id' => $orderId]);
        $result['items'] = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $result['items'][] = OrderItem::fromDatabaseRow($item)->toSummaryArray();
        }
        return $result;
    }

    /** Chi huy duoc don chua duoc nhan vien xac nhan. */
    public function cancelPending(int $userId, int $orderId): void
    {
        self::positiveId($userId);
        self::positiveId($orderId);
        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare(<<<'SQL'
SELECT id, status FROM orders
WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL
FOR UPDATE
SQL);
            $statement->execute(['id' => $orderId, 'user_id' => $userId]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new DomainException('Khong tim thay don hang cua ban.');
            }
            if ($row['status'] !== 'pending_confirmation') {
                throw new DomainException('Don hang nay khong the huy tu phia khach hang.');
            }

            $this->releaseHeldReservations($orderId, 'customer_cancel');
            $statement = $this->db->prepare(<<<'SQL'
UPDATE orders
SET status = 'cancelled', cancelled_at = UTC_TIMESTAMP(6),
    cancellation_reason = 'customer_cancel'
WHERE id = :id AND status = 'pending_confirmation'
SQL);
            $statement->execute(['id' => $orderId]);
            if ($statement->rowCount() !== 1) {
                throw new DomainException('Trang thai don hang da thay doi.');
            }
            $this->writeStatusHistory($orderId, 'cancelled', 'customer_cancel');
            $this->db->commit();
        } catch (Throwable $error) {
            $this->rollbackIfNeeded();
            throw $error;
        }
    }

    /**
     * Dung cho scheduler/cron cua nhom, KHONG mo public HTTP route.
     * Nhuan khong tu sua Core/cron cua Minh. Tra ve true neu da xu ly.
     */
    public function expirePending(int $orderId): bool
    {
        self::positiveId($orderId);
        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare(<<<'SQL'
SELECT id, status, (reservation_expires_at <= UTC_TIMESTAMP(6)) AS expired_now
FROM orders WHERE id = :id AND deleted_at IS NULL FOR UPDATE
SQL);
            $statement->execute(['id' => $orderId]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if ($row === false || $row['status'] !== 'pending_confirmation' || (int) $row['expired_now'] !== 1) {
                $this->db->commit();
                return false;
            }
            $this->releaseHeldReservations($orderId, 'reservation_expired');
            $statement = $this->db->prepare(<<<'SQL'
UPDATE orders SET status = 'expired'
WHERE id = :id AND status = 'pending_confirmation'
SQL);
            $statement->execute(['id' => $orderId]);
            if ($statement->rowCount() !== 1) {
                throw new DomainException('Khong the cap nhat don het han.');
            }
            $this->writeStatusHistory($orderId, 'expired', 'reservation_expired');
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            $this->rollbackIfNeeded();
            throw $error;
        }
    }

    private function lockCustomer(int $userId): void
    {
        $statement = $this->db->prepare(<<<'SQL'
SELECT u.id FROM users u
JOIN user_has_roles ur ON ur.user_id = u.id AND ur.deleted_at IS NULL
JOIN roles r ON r.id = ur.role_id AND r.code = 'customer' AND r.deleted_at IS NULL
WHERE u.id = :user_id AND u.status = 'active' AND u.deleted_at IS NULL
LIMIT 1 FOR UPDATE
SQL);
        $statement->execute(['user_id' => $userId]);
        if ($statement->fetchColumn() === false) {
            throw new DomainException('Tai khoan khong co quyen dat hang.');
        }
    }

    private function activeCartId(int $userId): ?int
    {
        $statement = $this->db->prepare(<<<'SQL'
SELECT id FROM carts
WHERE user_id = :user_id AND deleted_at IS NULL
ORDER BY id ASC LIMIT 1 FOR UPDATE
SQL);
        $statement->execute(['user_id' => $userId]);
        $raw = $statement->fetchColumn();
        return $raw === false ? null : (int) $raw;
    }

    /** @return list<array<string,mixed>> */
    private function lockedCartItems(int $cartId): array
    {
        // Chot gia tu server (same query as CartRepository), khong doc POST.
        $statement = $this->db->prepare(<<<'SQL'
SELECT ci.id AS cart_item_id, ci.variant_id, ci.quantity,
       p.name AS product_name, p.warranty_months, p.warranty_terms,
       v.sku, co.name AS color_name,
       pc.storage_gb, pc.ram_gb, pc.vat_rate, pc.vat_applicable,
       CASE WHEN pc.sale_price IS NOT NULL AND pc.sale_price > 0
                 AND (pc.sale_starts_at IS NULL OR pc.sale_starts_at <= UTC_TIMESTAMP(6))
                 AND (pc.sale_ends_at IS NULL OR pc.sale_ends_at >= UTC_TIMESTAMP(6))
            THEN pc.sale_price ELSE pc.list_price END AS unit_price
FROM cart_items ci
JOIN product_variants v ON v.id = ci.variant_id AND v.is_active = 1 AND v.deleted_at IS NULL
JOIN product_configurations pc ON pc.id = v.configuration_id AND pc.is_active = 1 AND pc.deleted_at IS NULL
JOIN products p ON p.id = pc.product_id AND p.status = 'active' AND p.deleted_at IS NULL
JOIN colors co ON co.id = v.color_id AND co.is_active = 1 AND co.deleted_at IS NULL
JOIN brands b ON b.id = p.brand_id AND b.is_active = 1 AND b.deleted_at IS NULL
JOIN categories cat ON cat.id = p.category_id AND cat.is_active = 1 AND cat.deleted_at IS NULL
WHERE ci.cart_id = :cart_id AND ci.deleted_at IS NULL
ORDER BY ci.variant_id ASC, ci.id ASC FOR UPDATE
SQL);
        $statement->execute(['cart_id' => $cartId]);
        $items = $statement->fetchAll(PDO::FETCH_ASSOC);

        $count = $this->db->prepare(<<<'SQL'
SELECT COUNT(*) FROM cart_items
WHERE cart_id = :cart_id AND deleted_at IS NULL
SQL);
        $count->execute(['cart_id' => $cartId]);
        $expected = (int) $count->fetchColumn();
        if ($expected !== count($items)) {
            throw new DomainException('Gio hang co san pham da ngung ban, vui long kiem tra lai.');
        }
        return $items;
    }

    /** @param array<string,mixed> $item */
    private function insertOrderItem(int $orderId, array $item): int
    {
        $statement = $this->db->prepare(<<<'SQL'
INSERT INTO order_items (
    order_id, variant_id, product_name, sku, color_name,
    storage_gb, ram_gb, quantity, unit_price, vat_rate,
    vat_applicable, line_tax, line_total, warranty_months, warranty_terms
) VALUES (
    :order_id, :variant_id, :product_name, :sku, :color_name,
    :storage_gb, :ram_gb, :quantity, :unit_price, :vat_rate,
    :vat_applicable, :line_tax, :line_total, :warranty_months, :warranty_terms
)
SQL);
        $statement->execute([
            'order_id' => $orderId,
            'variant_id' => $item['variant_id'],
            'product_name' => $item['product_name'],
            'sku' => $item['sku'],
            'color_name' => $item['color_name'],
            'storage_gb' => $item['storage_gb'],
            'ram_gb' => $item['ram_gb'],
            'quantity' => $item['quantity'],
            'unit_price' => Money::decimal($item['unit_cents']),
            'vat_rate' => $item['vat_rate'],
            'vat_applicable' => $item['vat_applicable'],
            'line_tax' => Money::decimal($item['tax_cents']),
            'line_total' => Money::decimal($item['line_cents']),
            'warranty_months' => $item['warranty_months'],
            'warranty_terms' => $item['warranty_terms'],
        ]);
        $id = (int) $this->db->lastInsertId();
        if ($id < 1) {
            throw new DomainException('Khong the tao chi tiet don hang.');
        }
        return $id;
    }

    private function reserveInventory(int $orderId, int $orderItemId, int $variantId, int $needed): void
    {
        $statement = $this->db->prepare(<<<'SQL'
SELECT ib.id, ib.sellable_quantity FROM inventory_balances ib
JOIN warehouses w ON w.id = ib.warehouse_id AND w.deleted_at IS NULL
WHERE ib.variant_id = :variant_id AND ib.deleted_at IS NULL
  AND ib.sellable_quantity > 0
ORDER BY ib.id ASC FOR UPDATE
SQL);
        $statement->execute(['variant_id' => $variantId]);
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $balance) {
            if ($needed === 0) {
                break;
            }
            $take = min($needed, (int) $balance['sellable_quantity']);
            if ($take < 1) {
                continue;
            }
            $update = $this->db->prepare(<<<'SQL'
UPDATE inventory_balances
SET sellable_quantity = sellable_quantity - :take_sellable,
    reserved_quantity = reserved_quantity + :take_reserved, version = version + 1
WHERE id = :balance_id AND sellable_quantity >= :min_sellable
SQL);
            $update->execute([
                'take_sellable' => $take,
                'take_reserved' => $take,
                'balance_id' => $balance['id'],
                'min_sellable' => $take,
            ]);
            if ($update->rowCount() !== 1) {
                throw new DomainException('Ton kho da thay doi, vui long thu lai.');
            }

            $reservation = $this->db->prepare(<<<'SQL'
INSERT INTO inventory_reservations (
    order_item_id, balance_id, quantity, status, expires_at
) SELECT :order_item_id, :balance_id, :quantity, 'held', reservation_expires_at
  FROM orders WHERE id = :order_id
SQL);
            $reservation->execute([
                'order_item_id' => $orderItemId,
                'balance_id' => $balance['id'],
                'quantity' => $take,
                'order_id' => $orderId,
            ]);
            $reservationId = (int) $this->db->lastInsertId();
            if ($reservationId < 1) {
                throw new DomainException('Khong the giu ton kho.');
            }

            $movement = $this->db->prepare(<<<'SQL'
INSERT INTO inventory_movements (
    balance_id, sellable_delta, reserved_delta,
    movement_type, reservation_id, idempotency_key
) VALUES (
    :balance_id, :sellable_delta, :reserved_delta,
    'reserve', :reservation_id, :idempotency_key
)
SQL);
            $movement->execute([
                'balance_id' => $balance['id'],
                'sellable_delta' => -$take,
                'reserved_delta' => $take,
                'reservation_id' => $reservationId,
                'idempotency_key' => "reserve:{$orderId}:{$reservationId}",
            ]);
            $needed -= $take;
        }
        if ($needed !== 0) {
            throw new DomainException('Khong du ton kho de dat hang.');
        }
    }

    private function releaseHeldReservations(int $orderId, string $reason): void
    {
        $statement = $this->db->prepare(<<<'SQL'
SELECT ir.id, ir.balance_id, ir.quantity
FROM inventory_reservations ir
JOIN order_items oi ON oi.id = ir.order_item_id
WHERE oi.order_id = :order_id AND oi.deleted_at IS NULL
  AND ir.status = 'held' AND ir.deleted_at IS NULL
ORDER BY ir.balance_id ASC, ir.id ASC FOR UPDATE
SQL);
        $statement->execute(['order_id' => $orderId]);
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $reservation) {
            $quantity = (int) $reservation['quantity'];
            $update = $this->db->prepare(<<<'SQL'
UPDATE inventory_balances
SET sellable_quantity = sellable_quantity + :add_sellable,
    reserved_quantity = reserved_quantity - :reduce_reserved,
    version = version + 1
WHERE id = :balance_id AND reserved_quantity >= :min_reserved
SQL);
            $update->execute([
                'add_sellable' => $quantity,
                'reduce_reserved' => $quantity,
                'balance_id' => $reservation['balance_id'],
                'min_reserved' => $quantity,
            ]);
            if ($update->rowCount() !== 1) {
                throw new DomainException('Khong the hoan ton kho, lien he quan tri.');
            }
            $update = $this->db->prepare(<<<'SQL'
UPDATE inventory_reservations
SET status = 'released', released_at = UTC_TIMESTAMP(6)
WHERE id = :id AND status = 'held'
SQL);
            $update->execute(['id' => $reservation['id']]);
            if ($update->rowCount() !== 1) {
                throw new DomainException('Reservation da thay doi, huy thao tac.');
            }
            $movement = $this->db->prepare(<<<'SQL'
INSERT INTO inventory_movements (
    balance_id, sellable_delta, reserved_delta,
    movement_type, reservation_id, idempotency_key
) VALUES (
    :balance_id, :sellable_delta, :reserved_delta,
    'release', :reservation_id, :idempotency_key
)
SQL);
            $movement->execute([
                'balance_id' => $reservation['balance_id'],
                'sellable_delta' => $quantity,
                'reserved_delta' => -$quantity,
                'reservation_id' => $reservation['id'],
                'idempotency_key' => "{$reason}:{$orderId}:{$reservation['id']}",
            ]);
        }
    }

    private function writeStatusHistory(int $orderId, string $toStatus, string $reason): void
    {
        $statement = $this->db->prepare(<<<'SQL'
INSERT INTO order_status_history (order_id, from_status, to_status, reason)
VALUES (:order_id, 'pending_confirmation', :to_status, :reason)
SQL);
        $statement->execute([
            'order_id' => $orderId,
            'to_status' => $toStatus,
            'reason' => $reason,
        ]);
    }

    private function rollbackIfNeeded(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }

    private static function validateCheckout(int $userId, string $key, string $name, string $phone, string $address): void
    {
        self::positiveId($userId);
        if (preg_match('/^[a-f0-9]{48}$/D', $key) !== 1) {
            throw new DomainException('Ma checkout khong hop le.');
        }
        if ($name === '' || strlen($name) > 200) {
            throw new DomainException('Ten nguoi nhan khong hop le.');
        }
        if (preg_match('/^\+?[0-9]{9,15}$/D', $phone) !== 1) {
            throw new DomainException('So dien thoai khong hop le.');
        }
        if (strlen($address) < 10 || strlen($address) > 500) {
            // Cho den khi co delivery_method chinh thuc, khong gia lap pickup.
            throw new DomainException('Dia chi giao hang khong hop le.');
        }
    }

    private static function positiveId(int $id): void
    {
        if ($id < 1) {
            throw new DomainException('ID khong hop le.');
        }
    }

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
