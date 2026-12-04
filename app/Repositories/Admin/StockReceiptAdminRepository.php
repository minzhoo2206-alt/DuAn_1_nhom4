<?php
declare(strict_types=1);
namespace App\Repositories\Admin;

use PDO;
use InvalidArgumentException;
use OutOfBoundsException;

final class StockReceiptAdminRepository
{
    public function __construct(private PDO $db) {}

    private const JOINS = ' FROM stock_receipts r JOIN warehouses w ON w.id=r.warehouse_id LEFT JOIN suppliers s ON s.id=r.supplier_id ';
    private const VARIANTS = ' FROM product_variants v JOIN product_configurations c ON c.id=v.configuration_id JOIN products p ON p.id=c.product_id JOIN colors co ON co.id=v.color_id ';
    // Hidden products may be stocked before they are published; deleted or inactive variants/configurations/colors may not.
    private const ELIGIBLE = 'v.deleted_at IS NULL AND v.is_active=1 AND c.deleted_at IS NULL AND c.is_active=1 AND p.deleted_at IS NULL AND co.deleted_at IS NULL AND co.is_active=1';

    private function search(string $q): array
    {
        $where = 'r.deleted_at IS NULL';
        $params = [];
        if ($q !== '') {
            $term = '%' . strtr($q, ['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
            $where .= " AND (r.public_id LIKE :u ESCAPE '!' OR r.reference LIKE :ref ESCAPE '!' OR w.name LIKE :w ESCAPE '!' OR s.name LIKE :s ESCAPE '!')";
            $params = ['u'=>$term,'ref'=>$term,'w'=>$term,'s'=>$term];
        }
        return [$where,$params];
    }
    public function count(string $q): int
    {
        [$where,$params]=$this->search($q);
        $stmt=$this->db->prepare('SELECT COUNT(*)'.self::JOINS.' WHERE '.$where);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }
    public function all(string $q,int $limit,int $offset): array
    {
        [$where,$params]=$this->search($q);
        $stmt=$this->db->prepare('SELECT r.*,w.name AS warehouse_name,s.name AS supplier_name,'.
            ' (SELECT COALESCE(SUM(i.quantity*i.unit_cost),0.00) FROM stock_receipt_items i WHERE i.receipt_id=r.id AND i.deleted_at IS NULL) AS total_cost'.
            self::JOINS.' WHERE '.$where.' ORDER BY r.id DESC LIMIT :lim OFFSET :off');
        foreach ($params as $key=>$val) $stmt->bindValue(':'.$key,$val,PDO::PARAM_STR);
        $stmt->bindValue(':lim',$limit,PDO::PARAM_INT);
        $stmt->bindValue(':off',$offset,PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    public function find(int $id): ?array
    {
        $stmt=$this->db->prepare('SELECT r.*,w.name AS warehouse_name,s.name AS supplier_name,'.
            ' (SELECT COALESCE(SUM(i.quantity*i.unit_cost),0.00) FROM stock_receipt_items i WHERE i.receipt_id=r.id AND i.deleted_at IS NULL) AS total_cost'.
            self::JOINS.' WHERE r.id=:id AND r.deleted_at IS NULL');
        $stmt->execute(['id'=>$id]);
        $r=$stmt->fetch(PDO::FETCH_ASSOC);
        if ($r===false) return null;
        $stmt=$this->db->prepare('SELECT i.*,i.quantity*i.unit_cost AS line_total,v.sku,p.name AS product_name,c.storage_gb,c.ram_gb,co.name AS color_name'.
            ' FROM stock_receipt_items i JOIN product_variants v ON v.id=i.variant_id JOIN product_configurations c ON c.id=v.configuration_id JOIN products p ON p.id=c.product_id JOIN colors co ON co.id=v.color_id'.
            ' WHERE i.receipt_id=:id AND i.deleted_at IS NULL ORDER BY i.id');
        $stmt->execute(['id'=>$id]);
        $r['items']=$stmt->fetchAll(PDO::FETCH_ASSOC);
        return $r;
    }
    public function options(): array
    {
        return [
            'warehouses'=>$this->db->query('SELECT id,code,name FROM warehouses WHERE deleted_at IS NULL ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC),
            'suppliers'=>$this->db->query('SELECT id,code,name FROM suppliers WHERE deleted_at IS NULL ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC),
            'variants'=>$this->db->query('SELECT v.id,v.sku,p.name AS product_name,c.storage_gb,c.ram_gb,co.name AS color_name'.self::VARIANTS.' WHERE '.self::ELIGIBLE.' ORDER BY p.name,v.sku')->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    private function lockEligible(string $sql,int $id,string $message): void
    {
        $stmt=$this->db->prepare($sql);
        $stmt->execute(['id'=>$id]);
        if ($stmt->fetchColumn()===false) throw new InvalidArgumentException($message);
    }

    /** Atomic header + lines. A savepoint supports caller-owned test transactions. */
    public function saveDraft(array $data,int $actorId,int $id=0): int
    {
        $own=!$this->db->inTransaction();
        $point='receipt_'.bin2hex(random_bytes(8));
        if ($own) $this->db->beginTransaction(); else $this->db->exec('SAVEPOINT '.$point);
        try {
            if ($id>0) {
                $stmt=$this->db->prepare('SELECT status FROM stock_receipts WHERE id=:id AND deleted_at IS NULL FOR UPDATE');
                $stmt->execute(['id'=>$id]);
                $status=$stmt->fetchColumn();
                if ($status===false) throw new OutOfBoundsException('Không tìm thấy phiếu nhập.');
                if ($status!=='draft') throw new InvalidArgumentException('Chỉ được sửa phiếu nháp.');
            }
            $this->lockEligible('SELECT id FROM warehouses WHERE id=:id AND deleted_at IS NULL FOR UPDATE',$data['warehouse_id'],'Kho không hợp lệ.');
            if ($data['supplier_id']!==null) $this->lockEligible('SELECT id FROM suppliers WHERE id=:id AND deleted_at IS NULL FOR UPDATE',$data['supplier_id'],'Nhà cung cấp không hợp lệ.');
            foreach ($data['items'] as $item) {
                $this->lockEligible('SELECT v.id'.self::VARIANTS.' WHERE v.id=:id AND '.self::ELIGIBLE.' FOR UPDATE',$item['variant_id'],'Phiên bản không hợp lệ hoặc đã ngừng sử dụng.');
            }
            $header=['warehouse'=>$data['warehouse_id'],'supplier'=>$data['supplier_id'],'reference'=>$data['reference'],'updated'=>$actorId];
            if ($id===0) {
                $stmt=$this->db->prepare("INSERT INTO stock_receipts (public_id,warehouse_id,supplier_id,status,reference,created_at,updated_at,created_by,updated_by) VALUES (:uuid,:warehouse,:supplier,'draft',:reference,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),:created,:updated)");
                $stmt->execute($header+['uuid'=>$data['public_id'],'created'=>$actorId]);
                $id=(int)$this->db->lastInsertId();
            } else {
                $stmt=$this->db->prepare("UPDATE stock_receipts SET warehouse_id=:warehouse,supplier_id=:supplier,reference=:reference,updated_at=UTC_TIMESTAMP(6),updated_by=:updated WHERE id=:id AND status='draft' AND deleted_at IS NULL");
                $stmt->execute($header+['id'=>$id]);
                // Preserve old draft lines as soft-deleted history; no stock changes.
                $stmt=$this->db->prepare('UPDATE stock_receipt_items SET deleted_at=UTC_TIMESTAMP(6),updated_at=UTC_TIMESTAMP(6),updated_by=:actor WHERE receipt_id=:id AND deleted_at IS NULL');
                $stmt->execute(['actor'=>$actorId,'id'=>$id]);
            }
            $stmt=$this->db->prepare('INSERT INTO stock_receipt_items (receipt_id,variant_id,quantity,unit_cost,created_at,updated_at,created_by,updated_by) VALUES (:receipt,:variant,:quantity,:cost,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),:created,:updated)');
            foreach ($data['items'] as $item) $stmt->execute(['receipt'=>$id,'variant'=>$item['variant_id'],'quantity'=>$item['quantity'],'cost'=>$item['unit_cost'],'created'=>$actorId,'updated'=>$actorId]);
            if ($own) $this->db->commit(); else $this->db->exec('RELEASE SAVEPOINT '.$point);
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                if ($own) $this->db->rollBack();
                else { $this->db->exec('ROLLBACK TO SAVEPOINT '.$point); $this->db->exec('RELEASE SAVEPOINT '.$point); }
            }
            throw $e;
        }
    }
}
