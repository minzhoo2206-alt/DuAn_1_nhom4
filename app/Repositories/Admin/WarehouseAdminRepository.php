<?php

declare(strict_types=1);
namespace App\Repositories\Admin;

use PDO;
use PDOStatement;
use OutOfBoundsException;

final class WarehouseAdminRepository
{
    private const FIELDS = 'id, code, name, address, created_at, updated_at, created_by, updated_by';

    public function __construct(private PDO $db) {}

    private function search(string $q): array
    {
        $where = 'deleted_at IS NULL';
        $params = [];
        if ($q !== '') {
            $pattern = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where .= " AND (code LIKE :q_code ESCAPE '!' OR name LIKE :q_name ESCAPE '!' OR address LIKE :q_address ESCAPE '!')";
            $params = ['q_code' => $pattern, 'q_name' => $pattern, 'q_address' => $pattern];
        }
        return [$where, $params];
    }

    private function bind(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }

    public function count(string $q = ''): int
    {
        [$where, $params] = $this->search($q);
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM warehouses WHERE ' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function all(string $q, int $limit, int $offset): array
    {
        [$where, $params] = $this->search($q);
        $stmt = $this->db->prepare('SELECT ' . self::FIELDS . ' FROM warehouses WHERE ' . $where
            . ' ORDER BY id DESC LIMIT :limit OFFSET :offset');
        $this->bind($stmt, $params + ['limit' => $limit, 'offset' => $offset]);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT ' . self::FIELDS . ' FROM warehouses WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function codeExists(string $code, int $except = 0): bool
    {
        // Keep codes unique even after soft deletion, consistent with local UNIQUE(code).
        $stmt = $this->db->prepare('SELECT 1 FROM warehouses WHERE code = :code AND id <> :id LIMIT 1');
        $stmt->execute(['code' => $code, 'id' => $except]);
        return $stmt->fetchColumn() !== false;
    }

    public function create(array $data, int $actorId): int
    {
        $stmt = $this->db->prepare('INSERT INTO warehouses (code, name, address, created_at, updated_at, created_by, updated_by)
            VALUES (:code, :name, :address, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6), :created_by, :updated_by)');
        $stmt->execute(['code' => $data['code'], 'name' => $data['name'], 'address' => $data['address'], 'created_by' => $actorId, 'updated_by' => $actorId]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data, int $actorId): void
    {
        $stmt = $this->db->prepare('UPDATE warehouses SET code = :code, name = :name, address = :address, updated_at = UTC_TIMESTAMP(6), updated_by = :updated_by
            WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['code' => $data['code'], 'name' => $data['name'], 'address' => $data['address'], 'updated_by' => $actorId, 'id' => $id]);
        if ($stmt->rowCount() === 0 && $this->find($id) === null) {
            throw new OutOfBoundsException('Không tìm thấy kho.');
        }
    }
}
