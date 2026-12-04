<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Repositories\Store\OrderRepository;
use DomainException;

/**
 * FOURTECH N4 - Checkout/Order business validation.
 *
 * IMPORTANT: This version supports DELIVERY with a real shipping address only.
 * The 59-table schema has no agreed delivery_method contract. Do not infer
 * pickup from blank address or zero shipping_fee.
 *
 * OrderRepository owns locking, price snapshots, atomic stock reservation,
 * transaction, idempotency, and cancellation. This class must not duplicate SQL.
 */
final class CheckoutService
{
    public function __construct(
        private OrderRepository $orders,
        private CryptoService $crypto
    ) {}

    /**
     * @return array{id:int,reused:bool}
     */
    public function place(
        int $userId,
        string $key,
        string $name,
        string $phone,
        string $address
    ): array {
        self::positiveId($userId, 'Nguoi dung');

        // Checkout key comes from session, not from a self-created POST value.
        if (preg_match('/^[a-f0-9]{48}$/D', $key) !== 1) {
            throw new DomainException('Ma checkout khong hop le. Hay mo lai trang checkout.');
        }

        $name = trim($name);
        if ($name === '' || strlen($name) > 200) {
            throw new DomainException('Ten nguoi nhan khong hop le (toi da 200 byte).');
        }

        // Same Vietnamese mobile normalization convention as N2 Auth.
        // The repository receives a canonical number for stable request_hash.
        $phone = $this->crypto->normalizePhone($phone);

        $address = trim($address);
        if (strlen($address) < 10 || strlen($address) > 500) {
            throw new DomainException(
                'Dia chi giao hang phai tu 10 den 500 byte. ' .
                'Nhan tai cua hang chua duoc ho tro tren backend N4.'
            );
        }

        return $this->orders->checkout($userId, $key, $name, $phone, $address, $this->crypto);
    }

    /** @return list<array<string,mixed>> */
    public function history(int $userId): array
    {
        self::positiveId($userId, 'Nguoi dung');
        return $this->orders->forUser($userId);
    }

    /** @return array<string,mixed>|null */
    public function detail(int $userId, int $orderId): ?array
    {
        self::positiveId($userId, 'Nguoi dung');
        self::positiveId($orderId, 'Don hang');

        $order = $this->orders->detail($userId, $orderId);
        if ($order === null) {
            return null;
        }

        // Decrypt only after the repository has checked order ownership.
        // Never forward ciphertext or internal idempotency identifiers to View.
        foreach (['recipient_name', 'phone', 'address'] as $field) {
            $encryptedKey = $field . '_ciphertext';
            if (!array_key_exists($encryptedKey, $order) || !is_string($order[$encryptedKey])) {
                throw new DomainException('Du lieu don hang chua day du.');
            }
            $order[$field] = $this->crypto->decrypt($order[$encryptedKey]);
            unset($order[$encryptedKey]);
        }
        unset($order['checkout_key'], $order['request_hash']);

        return $order;
    }

    public function cancel(int $userId, int $orderId): void
    {
        self::positiveId($userId, 'Nguoi dung');
        self::positiveId($orderId, 'Don hang');
        $this->orders->cancelPending($userId, $orderId);
    }

    private static function positiveId(int $id, string $label): void
    {
        if ($id < 1) {
            throw new DomainException($label . ' khong hop le.');
        }
    }
}
