<?php

declare(strict_types=1);

namespace App\Models\Store;

use DateTimeImmutable;
use DateTimeZone;
use UnexpectedValueException;

/**
 * N4 - Model doc don hang cua khach (khong truy van SQL, khong doc POST).
 *
 * Chi nhan snapshot da lay tu MySQL, khong giu checkout_key, request_hash,
 * ten/so dien thoai/dia chi da ma hoa. PII xu ly o Service/Repository.
 */
final class Order
{
    public const STATUSES = [
        'pending_confirmation', 'confirmed', 'packing', 'shipped',
        'delivered', 'delivery_failed', 'returning', 'returned',
        'cancelled', 'rejected', 'expired',
    ];

    private function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $userId,
        public readonly string $status,
        public readonly int $itemsTotalCents,
        public readonly int $taxTotalCents,
        public readonly int $shippingFeeCents,
        public readonly int $codTotalCents,
        public readonly ?DateTimeImmutable $reservationExpiresAt,
    ) {}

    /** @param array<string, mixed> $row Ket qua SELECT tu bang orders */
    public static function fromDatabaseRow(array $row): self
    {
        $publicId = $row['public_id'] ?? null;
        $status = $row['status'] ?? null;
        $rawExpiry = $row['reservation_expires_at'] ?? null;

        if (!is_string($publicId) || preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[47][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
            $publicId
        ) !== 1) {
            throw new UnexpectedValueException('UUID don hang khong hop le.');
        }
        if (!is_string($status) || !in_array($status, self::STATUSES, true)) {
            throw new UnexpectedValueException('Trang thai don hang khong hop le.');
        }

        return new self(
            self::positiveId($row['id'] ?? null, 'id'),
            strtolower($publicId),
            self::positiveId($row['user_id'] ?? null, 'user_id'),
            $status,
            self::moneyCents($row['items_total'] ?? null, 'items_total'),
            self::moneyCents($row['tax_total'] ?? null, 'tax_total'),
            self::moneyCents($row['shipping_fee'] ?? null, 'shipping_fee'),
            self::moneyCents($row['cod_total'] ?? null, 'cod_total'),
            self::utcDate($rawExpiry),
        );
    }

    /** Khach duoc yeu cau huy truoc khi nhan vien xac nhan. */
    public function canCustomerCancel(): bool
    {
        return $this->status === 'pending_confirmation';
    }

    public function reservationExpiredAt(DateTimeImmutable $now): bool
    {
        return $this->reservationExpiresAt !== null
            && $this->reservationExpiresAt <= $now;
    }

    /** Khong tra ma checkout, request hash, hoac PII da ma hoa ra View. */
    public function toSummaryArray(): array
    {
        return [
            'id' => $this->id,
            'public_id' => $this->publicId,
            'status' => $this->status,
            'items_total' => self::decimal($this->itemsTotalCents),
            'tax_total' => self::decimal($this->taxTotalCents),
            'shipping_fee' => self::decimal($this->shippingFeeCents),
            'cod_total' => self::decimal($this->codTotalCents),
            'reservation_expires_at' => $this->reservationExpiresAt?->format('Y-m-d H:i:s.u'),
        ];
    }

    private static function positiveId(mixed $value, string $name): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1) {
            $id = filter_var($value, FILTER_VALIDATE_INT);
            if ($id !== false && $id > 0) {
                return $id;
            }
        }
        throw new UnexpectedValueException("{$name} khong hop le.");
    }

    /** DECIMAL(15,2): xu ly bang integer cents, khong dung float. */
    private static function moneyCents(mixed $value, string $name): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw new UnexpectedValueException("{$name} phai la DECIMAL string.");
        }
        $raw = (string) $value;
        if (preg_match('/^(?:0|[1-9][0-9]{0,12})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw new UnexpectedValueException("{$name} khong hop le.");
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private static function decimal(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function utcDate(mixed $raw): ?DateTimeImmutable
    {
        if ($raw === null) {
            return null;
        }
        if (!is_string($raw)) {
            throw new UnexpectedValueException('Ngay het han giu hang khong hop le.');
        }
        $utc = new DateTimeZone('UTC');
        foreach (['Y-m-d H:i:s.u', 'Y-m-d H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $raw, $utc);
            if ($date !== false && $date->format($format) === $raw) {
                return $date;
            }
        }
        throw new UnexpectedValueException('Ngay het han giu hang khong hop le.');
    }
}
