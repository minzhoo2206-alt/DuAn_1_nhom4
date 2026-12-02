<?php

declare(strict_types=1);

namespace App\Repositories\Store;

use App\Core\Database;
use PDO;
use PDOStatement;

/**
 * Repository truy xuất dữ liệu sản phẩm FOURTECH.
 * Sử dụng PDO từ Core của Minh.
 */
final class ProductRepository implements ProductCatalogRepositoryInterface
{
    public function __construct(private ?PDO $db = null)
    {
        $this->db ??= Database::connection();
    }

    public function countActive(array $filters): int
    {
        [$where, $params] = $this->buildWhere($filters);

        $sql = "SELECT COUNT(*)
                FROM products p
                INNER JOIN brands b ON b.id = p.brand_id
                INNER JOIN categories c ON c.id = p.category_id
                WHERE {$where}";

        $statement = $this->db->prepare($sql);
        $this->bindFilters($statement, $params);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    public function listActive(
        array $filters,
        int $limit,
        int $offset
    ): array {
        [$where, $params] = $this->buildWhere($filters);

        // Gia tren danh sach phai theo dung luong/mau da loc.
        // Moi subquery su dung placeholder rieng (PDO native prepares).
        $minScope = $this->configurationMatchScope('pc', $filters, 'min', $params);
        $maxScope = $this->configurationMatchScope('pc', $filters, 'max', $params);

        $sql = "SELECT
                    p.id,
                    p.name,
                    p.slug,
                    p.description,
                    b.name AS brand_name,
                    c.name AS category_name,

                    (SELECT pi.storage_key
                     FROM product_images pi
                     WHERE pi.product_id = p.id
                       AND pi.deleted_at IS NULL
                     ORDER BY pi.sort_order ASC, pi.id ASC
                     LIMIT 1) AS thumbnail_key,

                    (SELECT MIN(
                        CASE
                            WHEN pc.sale_price IS NOT NULL
                             AND pc.sale_price > 0
                             AND (
                                 pc.sale_starts_at IS NULL
                                 OR pc.sale_starts_at <= UTC_TIMESTAMP(6)
                             )
                             AND (
                                 pc.sale_ends_at IS NULL
                                 OR pc.sale_ends_at >= UTC_TIMESTAMP(6)
                             )
                            THEN pc.sale_price
                            ELSE pc.list_price
                        END
                     )
                     FROM product_configurations pc
                     WHERE pc.product_id = p.id
                       AND pc.is_active = 1
                       AND pc.deleted_at IS NULL
                       {$minScope}
                    ) AS min_price,

                    (SELECT MAX(
                        CASE
                            WHEN pc.sale_price IS NOT NULL
                             AND pc.sale_price > 0
                             AND (
                                 pc.sale_starts_at IS NULL
                                 OR pc.sale_starts_at <= UTC_TIMESTAMP(6)
                             )
                             AND (
                                 pc.sale_ends_at IS NULL
                                 OR pc.sale_ends_at >= UTC_TIMESTAMP(6)
                             )
                            THEN pc.sale_price
                            ELSE pc.list_price
                        END
                     )
                     FROM product_configurations pc
                     WHERE pc.product_id = p.id
                       AND pc.is_active = 1
                       AND pc.deleted_at IS NULL
                       {$maxScope}
                    ) AS max_price

                FROM products p
                INNER JOIN brands b ON b.id = p.brand_id
                INNER JOIN categories c ON c.id = p.category_id
                WHERE {$where}
                ORDER BY p.created_at DESC, p.id DESC
                LIMIT :limit OFFSET :offset";

        $statement = $this->db->prepare($sql);
        $this->bindFilters($statement, $params);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findActiveBySlug(string $slug): ?array
    {
        $sql = "SELECT
                    p.id,
                    p.name,
                    p.slug,
                    p.description,
                    p.specifications,
                    p.warranty_months,
                    p.warranty_terms,
                    b.name AS brand_name,
                    c.name AS category_name
                FROM products p
                INNER JOIN brands b ON b.id = p.brand_id
                INNER JOIN categories c ON c.id = p.category_id
                WHERE p.slug = :slug
                  AND p.status = 'active'
                  AND p.deleted_at IS NULL
                  AND b.is_active = 1
                  AND b.deleted_at IS NULL
                  AND c.is_active = 1
                  AND c.deleted_at IS NULL
                LIMIT 1";

        $statement = $this->db->prepare($sql);
        $statement->execute(['slug' => $slug]);

        $product = $statement->fetch(PDO::FETCH_ASSOC);

        return $product === false ? null : $product;
    }

    public function imagesFor(int $productId): array
    {
        $sql = "SELECT
                    id,
                    storage_key,
                    alt_text,
                    sort_order
                FROM product_images
                WHERE product_id = :product_id
                  AND deleted_at IS NULL
                ORDER BY sort_order ASC, id ASC";

        $statement = $this->db->prepare($sql);
        $statement->execute(['product_id' => $productId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function configurationsAndVariantsFor(
        int $productId
    ): array {
        $sql = "SELECT
                    pc.id AS configuration_id,
                    pc.storage_gb,
                    pc.ram_gb,
                    pc.list_price,
                    pc.sale_price,
                    pc.sale_starts_at,
                    pc.sale_ends_at,
                    pc.vat_rate,
                    pc.vat_applicable,
                    pv.id AS variant_id,
                    pv.sku,
                    co.name AS color_name,

                    (
                        SELECT COALESCE(
                            SUM(ib.sellable_quantity),
                            0
                        )
                        FROM inventory_balances ib
                        INNER JOIN warehouses w
                            ON w.id = ib.warehouse_id
                           AND w.deleted_at IS NULL
                        WHERE ib.variant_id = pv.id
                          AND ib.deleted_at IS NULL
                    ) AS in_stock

                FROM product_configurations pc

                LEFT JOIN product_variants pv
                    ON pv.configuration_id = pc.id
                   AND pv.is_active = 1
                   AND pv.deleted_at IS NULL

                LEFT JOIN colors co
                    ON co.id = pv.color_id
                   AND co.is_active = 1
                   AND co.deleted_at IS NULL

                WHERE pc.product_id = :product_id
                  AND pc.is_active = 1
                  AND pc.deleted_at IS NULL

                ORDER BY
                    pc.storage_gb ASC,
                    pc.ram_gb ASC,
                    pc.id ASC,
                    pv.id ASC";

        $statement = $this->db->prepare($sql);
        $statement->execute(['product_id' => $productId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function activeBrands(): array
    {
        $sql = "SELECT id, name, slug
                FROM brands
                WHERE is_active = 1
                  AND deleted_at IS NULL
                ORDER BY name ASC, id ASC";

        return $this->db
            ->query($sql)
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function activeCategories(): array
    {
        $sql = "SELECT id, name, slug
                FROM categories
                WHERE is_active = 1
                  AND deleted_at IS NULL
                ORDER BY name ASC, id ASC";

        return $this->db
            ->query($sql)
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    private function buildWhere(array $filters): array
    {
        $where = "p.status = 'active'
                  AND p.deleted_at IS NULL
                  AND b.is_active = 1
                  AND b.deleted_at IS NULL
                  AND c.is_active = 1
                  AND c.deleted_at IS NULL
                  AND EXISTS (
                      SELECT 1
                      FROM product_configurations pc_all
                      WHERE pc_all.product_id = p.id
                        AND pc_all.is_active = 1
                        AND pc_all.deleted_at IS NULL
                  )";

        $params = [];

        if (($filters['q'] ?? '') !== '') {
            $where .= " AND (
                p.name LIKE :search_name
                OR p.description LIKE :search_description
            )";
            $params[':search_name'] = '%' . $filters['q'] . '%';
            $params[':search_description'] = '%' . $filters['q'] . '%';
        }

        if (($filters['brand'] ?? '') !== '') {
            $where .= " AND b.slug = :brand_slug";
            $params[':brand_slug'] = $filters['brand'];
        }

        if (($filters['category'] ?? '') !== '') {
            $where .= " AND c.slug = :category_slug";
            $params[':category_slug'] = $filters['category'];
        }

        // Mot EXISTS duy nhat dam bao RAM + storage + mau + gia
        // deu thuoc CUNG MOT configuration/variant hop le.
        if ($this->hasConfigurationFilters($filters)) {
            $scope = $this->configurationMatchScope('pc_filter', $filters, 'where', $params);
            $where .= " AND EXISTS (
                SELECT 1
                FROM product_configurations pc_filter
                WHERE pc_filter.product_id = p.id
                  AND pc_filter.is_active = 1
                  AND pc_filter.deleted_at IS NULL
                  {$scope}
            )";
        }

        return [$where, $params];
    }

    private function hasConfigurationFilters(array $filters): bool
    {
        return (string) ($filters['storage'] ?? '') !== ''
            || (string) ($filters['ram'] ?? '') !== ''
            || (string) ($filters['color'] ?? '') !== ''
            || ($filters['price'] ?? 'all') !== 'all';
    }

    /**
     * Dung chung scope loc cho countActive(), listActive() va min/max price.
     * Placeholder moi lan goi co suffix rieng de tuong thich PDO MySQL.
     */
    private function configurationMatchScope(
        string $alias,
        array $filters,
        string $suffix,
        array &$params
    ): string {
        if (!$this->hasConfigurationFilters($filters)) {
            return '';
        }

        $conditions = [];

        if ((string) ($filters['storage'] ?? '') !== '') {
            $parameter = ':scope_storage_' . $suffix;
            $conditions[] = "{$alias}.storage_gb = {$parameter}";
            $params[$parameter] = (int) $filters['storage'];
        }

        if ((string) ($filters['ram'] ?? '') !== '') {
            $parameter = ':scope_ram_' . $suffix;
            $conditions[] = "{$alias}.ram_gb = {$parameter}";
            $params[$parameter] = (int) $filters['ram'];
        }

        // Mot bien the mau dang hoat dong phai thuoc dung configuration.
        $variantSql = "EXISTS (
            SELECT 1
            FROM product_variants scope_pv
            INNER JOIN colors scope_co
                ON scope_co.id = scope_pv.color_id
               AND scope_co.is_active = 1
               AND scope_co.deleted_at IS NULL
            WHERE scope_pv.configuration_id = {$alias}.id
              AND scope_pv.is_active = 1
              AND scope_pv.deleted_at IS NULL";

        if ((string) ($filters['color'] ?? '') !== '') {
            $parameter = ':scope_color_' . $suffix;
            $variantSql .= " AND scope_co.slug = {$parameter}";
            $params[$parameter] = (string) $filters['color'];
        }
        $conditions[] = $variantSql . ')';

        if (($filters['price'] ?? 'all') !== 'all') {
            $effectivePrice = "(CASE
                WHEN {$alias}.sale_price IS NOT NULL
                 AND {$alias}.sale_price > 0
                 AND (
                     {$alias}.sale_starts_at IS NULL
                     OR {$alias}.sale_starts_at <= UTC_TIMESTAMP(6)
                 )
                 AND (
                     {$alias}.sale_ends_at IS NULL
                     OR {$alias}.sale_ends_at >= UTC_TIMESTAMP(6)
                 )
                THEN {$alias}.sale_price
                ELSE {$alias}.list_price
            END)";

            if ($filters['price'] === 'under5') {
                $parameter = ':scope_price_max_' . $suffix;
                $conditions[] = "{$effectivePrice} < {$parameter}";
                $params[$parameter] = 5000000;
            } elseif ($filters['price'] === '5to10') {
                $low = ':scope_price_min_' . $suffix;
                $high = ':scope_price_max_' . $suffix;
                $conditions[] = "{$effectivePrice} BETWEEN {$low} AND {$high}";
                $params[$low] = 5000000;
                $params[$high] = 10000000;
            } elseif ($filters['price'] === 'over10') {
                $parameter = ':scope_price_min_' . $suffix;
                $conditions[] = "{$effectivePrice} > {$parameter}";
                $params[$parameter] = 10000000;
            }
        }

        return ' AND ' . implode(' AND ', $conditions);
    }

    private function bindFilters(
        PDOStatement $statement,
        array $params
    ): void {
        foreach ($params as $name => $value) {
            $statement->bindValue(
                $name,
                $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }
    }
}
