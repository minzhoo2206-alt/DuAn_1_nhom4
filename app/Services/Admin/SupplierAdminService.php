<?php

declare(strict_types=1);
namespace App\Services\Admin;

use App\Repositories\Admin\SupplierAdminRepository;
use InvalidArgumentException;
use OutOfBoundsException;
use PDOException;

final class SupplierAdminService
{
    public function __construct(private SupplierAdminRepository $suppliers) {}

    public static function validate(array $input): array
    {
        $code = is_string($input['code'] ?? null) ? strtoupper(trim($input['code'])) : '';
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        if (preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,49}\z/', $code) !== 1) {
            throw new InvalidArgumentException('Mã nhà cung cấp phải từ 1 đến 50 ký tự, gồm chữ, số, dấu gạch ngang hoặc gạch dưới.');
        }
        if (preg_match('/\A[^\p{C}]{1,200}\z/u', $name) !== 1 || preg_match('/\A\s*\z/u', $name) === 1) {
            throw new InvalidArgumentException('Tên nhà cung cấp phải từ 1 đến 200 ký tự hợp lệ.');
        }
        // Whitelist: never trust client-provided audit fields or contact ciphertext.
        return ['code' => $code, 'name' => $name];
    }

    public static function normalizeSearch(string $q): string
    {
        $q = trim($q);
        if (preg_match('/\A[^\p{C}]{0,200}\z/u', $q) !== 1) {
            throw new InvalidArgumentException('Từ khóa tìm kiếm không hợp lệ hoặc quá dài.');
        }
        return $q;
    }

    public function listing(string $q = '', int $page = 1, int $perPage = 20): array
    {
        $q = self::normalizeSearch($q);
        $perPage = max(1, min(100, $perPage));
        $total = $this->suppliers->count($q);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $totalPages);
        return [
            'suppliers' => $this->suppliers->all($q, $perPage, ($page - 1) * $perPage),
            'q' => $q, 'total' => $total, 'page' => $page,
            'per_page' => $perPage, 'total_pages' => $totalPages,
        ];
    }

    public function find(int $id): ?array
    {
        return $id > 0 ? $this->suppliers->find($id) : null;
    }

    // actorId must come from authenticated server-side identity, never from POST.
    public function save(array $input, int $actorId, int $id = 0): int
    {
        if ($actorId <= 0 || $id < 0) {
            throw new InvalidArgumentException('ID tài khoản hoặc nhà cung cấp không hợp lệ.');
        }
        if ($id !== 0 && $this->find($id) === null) {
            throw new OutOfBoundsException('Không tìm thấy nhà cung cấp.');
        }
        $data = self::validate($input);
        if ($this->suppliers->codeExists($data['code'], $id)) {
            throw new InvalidArgumentException('Mã nhà cung cấp đã tồn tại.');
        }
        try {
            if ($id === 0) {
                return $this->suppliers->create($data, $actorId);
            }
            $this->suppliers->update($id, $data, $actorId);
            return $id;
        } catch (PDOException $e) {
            // Unique constraint also protects concurrent requests.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new InvalidArgumentException('Mã nhà cung cấp đã tồn tại.', 0, $e);
            }
            throw $e;
        }
    }
}
