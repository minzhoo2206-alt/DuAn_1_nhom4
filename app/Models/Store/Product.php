<?php

declare(strict_types=1);

namespace App\Models\Store;

use InvalidArgumentException;

/**
 * Read Model cho mot san pham tren danh sach Store.
 *
 * Gia min/max la gia hieu luc do ProductRepository tinh tu product_configurations.
 * Model khong tinh lai khuyen mai, khong suy doan ton kho, va khong truy van PDO.
 */
final class Product
{
    private function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly ?string $description,
        public readonly string $brandName,
        public readonly string $categoryName,
        public readonly ?string $thumbnailKey,
        public readonly ?string $minPrice,
        public readonly ?string $maxPrice,
        private readonly ?int $minPriceCents,
        private readonly ?int $maxPriceCents,
    ) {}

    /** @param array<string, mixed> $row Ket qua listActive() cua ProductRepository */
    public static function fromCatalogRow(array $row): self
    {
        $id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new InvalidArgumentException('ID san pham khong hop le.');
        }

        $name = self::requiredText($row, 'name');
        $slug = self::requiredText($row, 'slug');
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) !== 1) {
            throw new InvalidArgumentException('Slug san pham khong hop le.');
        }

        $minPrice = self::optionalMoney($row['min_price'] ?? null);
        $maxPrice = self::optionalMoney($row['max_price'] ?? null);
        $minCents = self::moneyToCents($minPrice);
        $maxCents = self::moneyToCents($maxPrice);

        if (($minCents === null) !== ($maxCents === null)) {
            throw new InvalidArgumentException('Khoang gia san pham khong day du.');
        }
        if ($minCents !== null && $minCents > $maxCents) {
            throw new InvalidArgumentException('Gia thap nhat khong duoc lon hon gia cao nhat.');
        }

        return new self(
            (int) $id,
            $name,
            $slug,
            self::optionalText($row['description'] ?? null),
            self::requiredText($row, 'brand_name'),
            self::requiredText($row, 'category_name'),
            self::optionalText($row['thumbnail_key'] ?? null),
            $minPrice,
            $maxPrice,
            $minCents,
            $maxCents,
        );
    }

    public function hasPrice(): bool
    {
        return $this->minPriceCents !== null;
    }

    public function minimumPriceCents(): ?int
    {
        return $this->minPriceCents;
    }

    public function maximumPriceCents(): ?int
    {
        return $this->maxPriceCents;
    }

    /**
     * Giu nguyen contract san pham ma CatalogService N1 dang truyen cho View.
     * `available` chua co ket luan ton kho, vi vay luon la null.
     *
     * @return array<string, mixed>
     */
    public function toCatalogArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'brand_name' => $this->brandName,
            'category_name' => $this->categoryName,
            'thumbnail_key' => $this->thumbnailKey,
            'min_price' => $this->minPrice,
            'max_price' => $this->maxPrice,
            'available' => null,
        ];
    }

    /** @param array<string, mixed> $row */
    private static function requiredText(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("Truong {$key} khong hop le.");
        }
        return trim($value);
    }

    private static function optionalText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Truong van ban khong hop le.');
        }
        return $value;
    }

    private static function optionalMoney(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException('Gia phai la DECIMAL string hoac so nguyen.');
        }
        $money = (string) $value;
        // MySQL: DECIMAL(15,2) - toi da 13 chu so phan nguyen.
        if (preg_match('/^(?:0|[1-9][0-9]{0,12})(?:\.[0-9]{1,2})?$/D', $money) !== 1) {
            throw new InvalidArgumentException('Gia san pham khong hop le.');
        }
        return $money;
    }

    private static function moneyToCents(?string $money): ?int
    {
        if ($money === null) {
            return null;
        }
        [$integer, $fraction] = array_pad(explode('.', $money, 2), 2, '');
        return ((int) $integer * 100) + (int) str_pad($fraction, 2, '0');
    }
}
