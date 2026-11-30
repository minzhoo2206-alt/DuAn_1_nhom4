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
        $minScope = $this->configurationPriceScope('pc', $filters, 'min', $params);
        $maxScope = $this->configurationPriceScope('pc', $filters, 'max', $params);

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
                      FROM product_configurations pc
                      WHERE pc.product_id = p.id
                        AND pc.is_active = 1
                        AND pc.deleted_at IS NULL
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

        // N1 - Loc theo dung luong va mau sac
        $storage = (string) ($filters['storage'] ?? '');
        $color = (string) ($filters['color'] ?? '');

        if ($storage !== '' || $color !== '') {
            $where .= " AND EXISTS (
                SELECT 1
                FROM product_configurations filter_pc

                INNER JOIN product_variants filter_pv
                    ON filter_pv.configuration_id = filter_pc.id
                   AND filter_pv.is_active = 1
                   AND filter_pv.deleted_at IS NULL

                INNER JOIN colors filter_co
                    ON filter_co.id = filter_pv.color_id
                   AND filter_co.is_active = 1
                   AND filter_co.deleted_at IS NULL

                WHERE filter_pc.product_id = p.id
                  AND filter_pc.is_active = 1
                  AND filter_pc.deleted_at IS NULL";

            if ($storage !== '') {
                $where .= "
                    AND filter_pc.storage_gb = :filter_storage";

                $params[':filter_storage'] = (int) $storage;
            }

            if ($color !== '') {
                $where .= "
                    AND filter_co.slug = :filter_color";

                $params[':filter_color'] = $color;
            }

            $where .= "
            )";
        }


        if (($filters['price'] ?? 'all') !== 'all') {
            // Gia loc khoang phai duoc tinh tu cau hinh phu hop.
            $priceScope = $this->configurationPriceScope('pcf', $filters, 'price', $params);

            $minimum = "(
                SELECT MIN(
                    CASE
                        WHEN pcf.sale_price IS NOT NULL
                         AND pcf.sale_price > 0
                         AND (
                             pcf.sale_starts_at IS NULL
                             OR pcf.sale_starts_at <= UTC_TIMESTAMP(6)
                         )
                         AND (
                             pcf.sale_ends_at IS NULL
                             OR pcf.sale_ends_at >= UTC_TIMESTAMP(6)
                         )
                        THEN pcf.sale_price
                        ELSE pcf.list_price
                    END
                )
                FROM product_configurations pcf
                WHERE pcf.product_id = p.id
                  AND pcf.is_active = 1
                  AND pcf.deleted_at IS NULL
                  {$priceScope}
            )";

            if ($filters['price'] === 'under5') {
                $where .= " AND {$minimum} < :price_upper";
                $params[':price_upper'] = 5000000;
            } elseif ($filters['price'] === '5to10') {
                // Tranh lap subquery/placeholder (loi HY093 voi PDO MySQL).
                $where .= " AND {$minimum} BETWEEN :price_lower AND :price_upper";
                $params[':price_lower'] = 5000000;
                $params[':price_upper'] = 10000000;
            } elseif ($filters['price'] === 'over10') {
                $where .= " AND {$minimum} > :price_lower";
                $params[':price_lower'] = 10000000;
            }
        }

        return [$where, $params];
    }

    /**
     * Gioi han cac cau hinh tham gia tinh gia theo storage/color.
     * Cac tham so ten rieng de khong lap placeholder trong cung cau SQL.
     */
    private function configurationPriceScope(
        string $alias,
        array $filters,
        string $suffix,
        array &$params
    ): string {
        $storage = (string) ($filters['storage'] ?? '');
        $color = (string) ($filters['color'] ?? '');

        if ($storage === '' && $color === '') {
            return '';
        }

        $conditions = [];

        if ($storage !== '') {
            $parameter = ':scope_storage_' . $suffix;
            $conditions[] = "{$alias}.storage_gb = {$parameter}";
            $params[$parameter] = (int) $storage;
        }

        // Ca storage va color phai nam tren cung mot configuration.
        // Gia phu thuoc configuration (dung luong), khong phu thuoc mau.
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

        if ($color !== '') {
            $parameter = ':scope_color_' . $suffix;
            $variantSql .= " AND scope_co.slug = {$parameter}";
            $params[$parameter] = $color;
        }

        $variantSql .= ')';
        $conditions[] = $variantSql;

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
