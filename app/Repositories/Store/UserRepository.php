<?php

declare(strict_types=1);

namespace App\Repositories\Store;

use App\Core\Database;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * N2 - Truy xuat tai khoan khach hang FOURTECH.
 *
 * Bang: users, roles, user_has_roles.
 * KHONG truyen mat khau ro vao Repository; chi truyen password_hash.
 * phoneLookupHash la chuoi binary 32 byte do Service tao bang HMAC.
 *
 * Luu y: AuthService va AuthController hien dang dung email de dang nhap;
 * can cap nhat chung truoc khi kiem thu dang ky/dang nhap that.
 */
final class UserRepository
{
    public function __construct(private ?PDO $db = null)
    {
        $this->db ??= Database::connection();
    }

    /** Dung cho xac minh email, khoi phuc mat khau va kiem tra trung email. */
    public function findByEmail(string $email): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, email, password_hash, status, failed_login_count,
                    locked_until, full_name_ciphertext
             FROM users
             WHERE email = :email AND deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['email' => strtolower(trim($email))]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Tim khach hang bang ma HMAC cua so dien thoai da chuan hoa.
     * Chuoi dau vao phai la binary 32 byte, KHONG phai hex 64 ky tu.
     */
    public function findByPhoneHash(string $phoneLookupHash): ?array
    {
        if (strlen($phoneLookupHash) !== 32) {
            throw new DomainException('Ma tra cuu so dien thoai khong hop le.');
        }

        $statement = $this->db->prepare(
            'SELECT id, email, password_hash, status, failed_login_count,
                    locked_until, full_name_ciphertext
             FROM users
             WHERE phone_lookup_hash = :phone_hash
               AND deleted_at IS NULL
             LIMIT 2'
        );
        $statement->bindValue(':phone_hash', $phoneLookupHash, PDO::PARAM_LOB);
        $statement->execute();

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 1) {
            // Khong chon ngau nhien mot tai khoan neu so dien thoai bi trung.
            throw new RuntimeException('Trung ma tra cuu so dien thoai trong database.');
        }

        return $rows[0] ?? null;
    }

    /** Dung cho StoreController::user() va AuthService::profile(). */
    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, public_id, email, phone_ciphertext,
                    status, full_name_ciphertext, email_verified_at,
                    last_login_at, created_at
             FROM users
             WHERE id = :id AND deleted_at IS NULL
             LIMIT 1'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Tao customer va gan role customer trong cung mot transaction.
     * Chu ky 4 tham so dau giu de de doi chieu voi AuthService cu.
     * Hai tham so cuoi BAT BUOC ve mat nghiep vu: khong tao khach hang
     * khong co so dien thoai, du bang users cho phep NULL.
     */
    public function create(
        string $email,
        string $passwordHash,
        ?string $encryptedName,
        bool $autoActivate,
        ?string $encryptedPhone = null,
        ?string $phoneLookupHash = null
    ): int {
        if ($encryptedPhone === null || $encryptedPhone === '' ||
            $phoneLookupHash === null || strlen($phoneLookupHash) !== 32) {
            throw new DomainException('So dien thoai la bat buoc khi dang ky.');
        }

        $this->db->beginTransaction();
        try {
            // Kiem tra trung truoc, nhung van can UNIQUE o MySQL de tranh race condition.
            $existing = $this->findByPhoneHash($phoneLookupHash);
            if ($existing !== null) {
                throw new DomainException('So dien thoai nay da duoc su dung.');
            }

            $roleStatement = $this->db->query(
                "SELECT id FROM roles WHERE code = 'customer' AND deleted_at IS NULL LIMIT 1"
            );
            $roleId = $roleStatement->fetchColumn();
            if ($roleId === false) {
                throw new RuntimeException('Khong tim thay vai tro customer trong MySQL.');
            }

            $status = $autoActivate ? 'active' : 'pending_verification';
            $insert = $this->db->prepare(
                'INSERT INTO users
                    (public_id, email, phone_ciphertext, phone_lookup_hash,
                     full_name_ciphertext, password_hash, status, email_verified_at)
                 VALUES
                    (:public_id, :email, :phone_ciphertext, :phone_lookup_hash,
                     :full_name_ciphertext, :password_hash, :status, :email_verified_at)'
            );
            $insert->bindValue(':public_id', self::uuid(), PDO::PARAM_STR);
            $insert->bindValue(':email', strtolower(trim($email)), PDO::PARAM_STR);
            $insert->bindValue(':phone_ciphertext', $encryptedPhone, PDO::PARAM_STR);
            $insert->bindValue(':phone_lookup_hash', $phoneLookupHash, PDO::PARAM_LOB);
            $insert->bindValue(':full_name_ciphertext', $encryptedName, $encryptedName === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $insert->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
            $insert->bindValue(':status', $status, PDO::PARAM_STR);
            $insert->bindValue(':email_verified_at', $autoActivate ? gmdate('Y-m-d H:i:s') : null,
                $autoActivate ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $insert->execute();

            $userId = (int) $this->db->lastInsertId();
            $assign = $this->db->prepare(
                'INSERT INTO user_has_roles (user_id, role_id) VALUES (:user_id, :role_id)'
            );
            $assign->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $assign->bindValue(':role_id', (int) $roleId, PDO::PARAM_INT);
            $assign->execute();

            $this->db->commit();
            return $userId;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function hasCustomerRole(int $userId): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1
             FROM user_has_roles ur
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE ur.user_id = :user_id
               AND ur.deleted_at IS NULL
               AND r.deleted_at IS NULL
               AND r.code = :role_code
             LIMIT 1'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':role_code', 'customer', PDO::PARAM_STR);
        $statement->execute();

        return $statement->fetchColumn() !== false;
    }

    public function loginFailed(int $id): void
    {
        $statement = $this->db->prepare(
            'UPDATE users
             SET locked_until = CASE
                     WHEN failed_login_count + 1 >= 5
                     THEN DATE_ADD(UTC_TIMESTAMP(6), INTERVAL 15 MINUTE)
                     ELSE locked_until
                 END,
                 failed_login_count = failed_login_count + 1
             WHERE id = :id AND deleted_at IS NULL'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();
    }

    public function loginSucceeded(int $id): void
    {
        $statement = $this->db->prepare(
            'UPDATE users
             SET last_login_at = UTC_TIMESTAMP(6),
                 failed_login_count = 0,
                 locked_until = NULL
             WHERE id = :id AND status = :active AND deleted_at IS NULL'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->bindValue(':active', 'active', PDO::PARAM_STR);
        $statement->execute();
    }

    public function updateName(int $id, string $encryptedName): void
    {
        $statement = $this->db->prepare(
            'UPDATE users
             SET full_name_ciphertext = :full_name
             WHERE id = :id AND status = :active AND deleted_at IS NULL'
        );
        $statement->bindValue(':full_name', $encryptedName, PDO::PARAM_STR);
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->bindValue(':active', 'active', PDO::PARAM_STR);
        $statement->execute();
    }

    /** UUID v4 su dung random_bytes; khong can them thu vien. */
    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' .
            substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' .
            substr($hex, 20, 12);
    }
}
