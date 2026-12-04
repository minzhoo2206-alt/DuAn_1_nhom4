<?php
declare(strict_types=1);
namespace App\Services\Admin;

use App\Repositories\Admin\StockReceiptAdminRepository;
use InvalidArgumentException;

/** Draft receipts only. No inventory or IMEI mutation. */
final class StockReceiptAdminService
{
    public function __construct(private StockReceiptAdminRepository $receipts) {}

    private static function positiveInt(mixed $value, string $label, int $max = PHP_INT_MAX): int
    {
        if (!is_int($value) && !is_string($value)) throw new InvalidArgumentException($label . ' không hợp lệ.');
        $s = (string)$value;
        $limit = (string)$max;
        if (!preg_match('/\A[1-9][0-9]*\z/', $s) || strlen($s) > strlen($limit)
            || (strlen($s) === strlen($limit) && strcmp($s, $limit) > 0)) {
            throw new InvalidArgumentException($label . ' không hợp lệ.');
        }
        return (int)$s;
    }

    public static function validateCost(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) throw new InvalidArgumentException('Giá nhập không hợp lệ.');
        $value = trim((string)$value);
        if (!preg_match('/\A(?:0|[1-9][0-9]{0,12})(?:\.[0-9]{1,2})?\z/', $value)) {
            throw new InvalidArgumentException('Giá nhập phải là số dương, tối đa 13 chữ số nguyên và 2 chữ số thập phân.');
        }
        $parts = explode('.', $value, 2);
        $decimal = $parts[0] . '.' . str_pad($parts[1] ?? '', 2, '0');
        if ($decimal === '0.00') throw new InvalidArgumentException('Giá nhập phải lớn hơn 0.');
        return $decimal;
    }

    public static function validate(array $input): array
    {
        $warehouse = self::positiveInt($input['warehouse_id'] ?? null, 'Kho');
        $supplier = $input['supplier_id'] ?? null;
        $supplier = ($supplier === '' || $supplier === null) ? null : self::positiveInt($supplier, 'Nhà cung cấp');
        $reference = $input['reference'] ?? '';
        if (!is_string($reference)) throw new InvalidArgumentException('Mã tham chiếu không hợp lệ.');
        $reference = trim($reference);
        if (!preg_match('/\A[^\p{C}]{0,100}\z/u', $reference)) throw new InvalidArgumentException('Mã tham chiếu tối đa 100 ký tự hợp lệ.');
        $items = $input['items'] ?? null;
        if (!is_array($items) || count($items) < 1 || count($items) > 50) throw new InvalidArgumentException('Phiếu phải có từ 1 đến 50 dòng.');
        $result = [];
        foreach ($items as $item) {
            if (!is_array($item)) throw new InvalidArgumentException('Dòng sản phẩm không hợp lệ.');
            $variant = self::positiveInt($item['variant_id'] ?? null, 'Phiên bản');
            if (isset($result[$variant])) throw new InvalidArgumentException('Không được trùng phiên bản trong một phiếu.');
            $result[$variant] = [
                'variant_id'=>$variant,
                'quantity'=>self::positiveInt($item['quantity'] ?? null, 'Số lượng', 10000),
                'unit_cost'=>self::validateCost($item['unit_cost'] ?? null),
            ];
        }
        ksort($result, SORT_NUMERIC);
        return ['warehouse_id'=>$warehouse, 'supplier_id'=>$supplier, 'reference'=>$reference === '' ? null : $reference, 'items'=>array_values($result)];
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 15) | 64);
        $b[8] = chr((ord($b[8]) & 63) | 128);
        $h = bin2hex($b);
        return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
    }

    public function save(array $input, int $actorId, int $id = 0): int
    {
        if ($actorId < 1 || $id < 0) throw new InvalidArgumentException('ID không hợp lệ.');
        // Actor must be supplied by the authenticated server-side controller.
        $data = self::validate($input);
        if ($id === 0) $data['public_id'] = self::uuid();
        return $this->receipts->saveDraft($data, $actorId, $id);
    }

    public function listing(string $q = '', int $page = 1, int $perPage = 20): array
    {
        $q = trim($q);
        if (!preg_match('/\A[^\p{C}]{0,200}\z/u', $q)) throw new InvalidArgumentException('Từ khóa không hợp lệ.');
        $perPage = max(1, min(100, $perPage));
        $total = $this->receipts->count($q);
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        return ['receipts'=>$this->receipts->all($q, $perPage, ($page-1)*$perPage), 'q'=>$q, 'total'=>$total, 'page'=>$page, 'total_pages'=>$pages, 'per_page'=>$perPage];
    }
    public function find(int $id): ?array { return $id > 0 ? $this->receipts->find($id) : null; }
    public function options(): array { return $this->receipts->options(); }
}
