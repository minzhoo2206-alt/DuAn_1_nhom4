<?php

declare(strict_types=1);

namespace Tests\Unit\Store;

use App\Models\Store\User;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Chay: vendor/bin/phpunit tests/Unit/Store/UserModelTest.php
 * Khong ket noi MySQL, khong tai .env, khong sua du lieu chung.
 */
final class UserModelTest extends TestCase
{
    private function row(array $changes = []): array
    {
        return array_replace([
            'id' => '15',
            'status' => 'active',
            'password_hash' => password_hash('Password#2026', PASSWORD_DEFAULT),
            'locked_until' => null,
        ], $changes);
    }

    public function testModelAcceptsPdoStringId(): void
    {
        self::assertSame(15, User::fromAuthRecord($this->row())->id());
    }

    public function testVerifiesPasswordWithoutExposingHash(): void
    {
        $user = User::fromAuthRecord($this->row());
        self::assertTrue($user->verifyPassword('Password#2026'));
        self::assertFalse($user->verifyPassword('wrong'));
    }

    public function testAccountStatusRule(): void
    {
        self::assertTrue(User::fromAuthRecord($this->row())->isActive());
        self::assertFalse(User::fromAuthRecord($this->row([
            'status' => 'pending_verification',
        ]))->isActive());
        self::assertFalse(User::fromAuthRecord($this->row([
            'status' => 'locked',
        ]))->isActive());
    }

    public function testFutureLockIsActiveUntilItExpires(): void
    {
        $now = new DateTimeImmutable('2026-12-02 10:00:00', new DateTimeZone('UTC'));
        $locked = User::fromAuthRecord($this->row([
            'locked_until' => '2026-12-02 10:15:00.123456',
        ]));
        self::assertTrue($locked->isLockedAt($now));

        $expired = User::fromAuthRecord($this->row([
            'locked_until' => '2026-12-02 09:59:59',
        ]));
        self::assertFalse($expired->isLockedAt($now));
        self::assertFalse(User::fromAuthRecord($this->row())->isLockedAt($now));
    }

    public function testRejectsInvalidId(): void
    {
        $this->expectException(UnexpectedValueException::class);
        User::fromAuthRecord($this->row(['id' => 0]));
    }

    public function testRejectsMissingHash(): void
    {
        $this->expectException(UnexpectedValueException::class);
        User::fromAuthRecord($this->row(['password_hash' => '']));
    }

    public function testRejectsInvalidLockDate(): void
    {
        $this->expectException(UnexpectedValueException::class);
        User::fromAuthRecord($this->row(['locked_until' => 'bad-date']));
    }
}
