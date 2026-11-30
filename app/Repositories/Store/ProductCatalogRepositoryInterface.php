<?php
declare(strict_types=1);

namespace App\Repositories\Store;

/**
 * Hop dong truy xuat du lieu Catalog - FOURTECH.
 */
interface ProductCatalogRepositoryInterface
{
    public function countActive(array $filters): int;

    public function listActive(
        array $filters,
        int $limit,
        int $offset
    ): array;

    public function findActiveBySlug(string $slug): ?array;

    public function imagesFor(int $productId): array;

    public function configurationsAndVariantsFor(
        int $productId
    ): array;

    public function activeBrands(): array;

    public function activeCategories(): array;
}
