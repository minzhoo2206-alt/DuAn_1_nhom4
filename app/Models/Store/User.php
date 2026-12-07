<?php

declare(strict_types=1);

namespace App\Models\Store;

use DateTimeImmutable;
use DateTimeZone;
use UnexpectedValueException;

/**
 * N2 - Model nghiep vu tai khoan khach hang.
 *
 * Khong chua SQL, HTTP, Session hay ma hoa PII. Repository chiu trach nhiem
 * lay du lieu tu MySQL; Model giu quy tac trang thai, khoa va kiem tra mat khau.
 * Mat khau hash duoc giu private va khong dua vao View.
 */
final class User
{
    private function __construct(
        private readonly int $id,
        private readonly string $status,
        private readonly string $passwordHash,
        private readonly ?DateTimeImmutable $lockedUntil
    ) {}

    /**
     * Tao Model tu ket qua UserRepository::findByPhoneHash().
     * Chi nhan du lieu xac thuc da lay tu database, khong nhan POST truc tiep.
     *
     * @param array<string, mixed> $record
     */
    public static function fromAuthRecord(array $record): self
    {
        $rawId = $record['id'] ?? null;
        $validId = is_int($rawId)
            || (is_string($rawId) && ctype_digit($rawId));
        $id = $validId ? (int) $rawId : 0;

        $status = $record['status'] ?? null;
        $passwordHash = $record['password_hash'] ?? null;
        $rawLockedUntil = $record['locked_until'] ?? null;

        if ($id <= 0 || !is_string($status) || $status === '' ||
            !is_string($passwordHash) || $passwordHash === '') {
            throw new UnexpectedValueException('Du lieu xac thuc trong database khong hop le.');
        }

        if ($rawLockedUntil !== null && !is_string($rawLockedUntil)) {
            throw new UnexpectedValueException('Thoi diem khoa tai khoan khong hop le.');
        }

        return new self(
            $id,
            $status,
            $passwordHash,
            self::parseLockedUntil($rawLockedUntil)
        );
    }

    public function id(): int
    {
        return $this->id;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function verifyPassword(string $password): bool
    {
        return password_verify($password, $this->passwordHash);
    }

    /** Thoi diem khoa luu trong MySQL la UTC, co the co phan microsecond. */
    public function isLockedAt(?DateTimeImmutable $now = null): bool
    {
        if ($this->lockedUntil === null) {
            return false;
        }

        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        return $this->lockedUntil > $now;
    }

    private static function parseLockedUntil(?string $raw): ?DateTimeImmutable
    {
        if ($raw === null) {
            return null;
        }

        $utc = new DateTimeZone('UTC');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $raw, $utc);
        if ($date === false) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        }
        if ($date === false) {
            throw new UnexpectedValueException('Thoi diem khoa tai khoan trong database khong hop le.');
        }
        return $date;
    }
}
