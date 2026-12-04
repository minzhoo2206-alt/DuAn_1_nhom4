<?php

declare(strict_types=1);

namespace App\Models\Store;

use UnexpectedValueException;

/**
 * N4 - Snapshot mot bien the da dat mua trong order_items.
 *
 * Gia/ten/RAM/dung luong phai lay tu database luc chot don, khong tu POST.
 * Model khong quyet dinh VAT co cong them vao gia hay da bao gom trong gia.
 */
final class OrderItem
{
    private function __construct(
        public readonly int $id,
        public readonly int $orderId,
        public readonly int $variantId,
        public readonly string $productName,
        public readonly string $sku,
        public readonly ?string $colorName,
        public readonly int $storageGb,
        public readonly int $ramGb,
        public readonly int $quantity,
        public readonly int $unitPriceCents,
        public readonly int $lineTaxCents,
        public readonly int $lineTotalCents,
        public readonly string $vatRate,
        public readonly bool $vatApplicable,
        public readonly int $warrantyMonths,
        public readonly ?string $warrantyTerms,
    ) {}

    /** @param array<string, mixed> $row Ket qua SELECT tu bang order_items */
    public static function fromDatabaseRow(array $row): self
    {
        $vatFlag = self::nonNegativeInt($row['vat_applicable'] ?? null, 'vat_applicable', 1);
        $vatRate = $row['vat_rate'] ?? null;
        if (!is_string($vatRate) && !is_int($vatRate)) {
            throw new UnexpectedValueException('vat_rate khong hop le.');
        }
        $vatRate = (string) $vatRate;
        if (preg_match('/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,2})?$/D', $vatRate) !== 1 || (float) $vatRate > 100) {
            throw new UnexpectedValueException('vat_rate khong hop le.');
        }

        return new self(
            self::positiveInt($row['id'] ?? null, 'id'),
            self::positiveInt($row['order_id'] ?? null, 'order_id'),
            self::positiveInt($row['variant_id'] ?? null, 'variant_id'),
            self::requiredText($row['product_name'] ?? null, 'product_name'),
            self::requiredText($row['sku'] ?? null, 'sku'),
            self::optionalText($row['color_name'] ?? null, 'color_name'),
            self::positiveInt($row['storage_gb'] ?? null, 'storage_gb', 65535),
            self::positiveInt($row['ram_gb'] ?? null, 'ram_gb', 65535),
            self::positiveInt($row['quantity'] ?? null, 'quantity'),
            self::moneyCents($row['unit_price'] ?? null, 'unit_price'),
            self::moneyCents($row['line_tax'] ?? null, 'line_tax'),
            self::moneyCents($row['line_total'] ?? null, 'line_total'),
            $vatRate,
            $vatFlag === 1,
            self::nonNegativeInt($row['warranty_months'] ?? null, 'warranty_months', 65535),
            self::optionalText($row['warranty_terms'] ?? null, 'warranty_terms'),
        );
    }

    /** Gia snapshot chinh xac: khong dung so thuc de tinh tien. */
    public function toSummaryArray(): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variantId,
            'product_name' => $this->productName,
            'sku' => $this->sku,
            'color_name' => $this->colorName,
            'storage_gb' => $this->storageGb,
            'ram_gb' => $this->ramGb,
            'quantity' => $this->quantity,
            'unit_price' => self::decimal($this->unitPriceCents),
            'line_tax' => self::decimal($this->lineTaxCents),
            'line_total' => self::decimal($this->lineTotalCents),
            'vat_rate' => $this->vatRate,
            'vat_applicable' => $this->vatApplicable,
            'warranty_months' => $this->warrantyMonths,
            'warranty_terms' => $this->warrantyTerms,
        ];
    }

    private static function requiredText(mixed $value, string $name): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new UnexpectedValueException("{$name} khong hop le.");
        }
        return trim($value);
    }

    private static function optionalText(mixed $value, string $name): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new UnexpectedValueException("{$name} khong hop le.");
        }
        return $value;
    }

    private static function positiveInt(mixed $value, string $name, int $max = PHP_INT_MAX): int
    {
        $result = self::nonNegativeInt($value, $name, $max);
        if ($result === 0) {
            throw new UnexpectedValueException("{$name} phai lon hon 0.");
        }
        return $result;
    }

    private static function nonNegativeInt(mixed $value, string $name, int $max): int
    {
        if (is_int($value)) {
            $result = $value;
        } elseif (is_string($value) && preg_match('/^(?:0|[1-9][0-9]*)$/D', $value) === 1) {
            $parsed = filter_var($value, FILTER_VALIDATE_INT);
            $result = $parsed === false ? -1 : $parsed;
        } else {
            $result = -1;
        }
        if ($result < 0 || $result > $max) {
            throw new UnexpectedValueException("{$name} khong hop le.");
        }
        return $result;
    }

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
}
