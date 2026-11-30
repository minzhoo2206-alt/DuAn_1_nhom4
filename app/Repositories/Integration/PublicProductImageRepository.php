<?php
declare(strict_types=1);
namespace App\Repositories\Integration;

use PDO;

final class PublicProductImageRepository
{
    public function __construct(private PDO $db) {}

    public function isVisible(string $key): bool
    {
        $sql = "SELECT 1 FROM product_images pi
                JOIN products p ON p.id = pi.product_id
                JOIN brands b ON b.id = p.brand_id
                JOIN categories c ON c.id = p.category_id
                WHERE pi.storage_key = :storage_key AND pi.deleted_at IS NULL
                  AND p.status = 'active' AND p.deleted_at IS NULL
                  AND b.is_active = 1 AND b.deleted_at IS NULL
                  AND c.is_active = 1 AND c.deleted_at IS NULL
                  AND EXISTS (SELECT 1 FROM product_configurations pc
                              WHERE pc.product_id = p.id
                                AND pc.is_active = 1 AND pc.deleted_at IS NULL)
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['storage_key' => $key]);
        return (bool) $stmt->fetchColumn();
    }
}
