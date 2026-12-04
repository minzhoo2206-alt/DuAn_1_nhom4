<?php

declare(strict_types=1);

use App\Models\Store\Order;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/app/Models/Store/Order.php';

final class OrderModelTest extends TestCase
{
    private function row(): array
    {
        return [
            'id' => '17',
            'public_id' => '123e4567-e89b-42d3-a456-426614174000',
            'user_id' => '3',
            'status' => 'pending_confirmation',
            'items_total' => '35980000.00',
            'tax_total' => '0.00',
            'shipping_fee' => '0.00',
            'cod_total' => '35980000.00',
            'reservation_expires_at' => '2026-12-05 10:00:00.000000',
            'recipient_name_ciphertext' => 'SENSITIVE_NEVER_RENDER',
        ];
    }

    public function testCreatesPendingOrderFromMysqlDecimals(): void
    {
        $o = Order::fromDatabaseRow($this->row());
        self::assertSame(17, $o->id);
        self::assertSame(3598000000, $o->itemsTotalCents);
        self::assertTrue($o->canCustomerCancel());
    }

    public function testSummaryDoesNotLeakPiiOrCheckoutKey(): void
    {
        $row = $this->row();
        $row['checkout_key'] = 'SECRET_KEY';
        $o = Order::fromDatabaseRow($row);
        self::assertSame('35980000.00', $o->toSummaryArray()['items_total']);
        self::assertArrayNotHasKey('recipient_name_ciphertext', $o->toSummaryArray());
        self::assertArrayNotHasKey('checkout_key', $o->toSummaryArray());
    }

    public function testCannotCancelAfterConfirmation(): void
    {
        $row = $this->row();
        $row['status'] = 'confirmed';
        self::assertFalse(Order::fromDatabaseRow($row)->canCustomerCancel());
    }

    public function testAllElevenSchemaStatusesAccepted(): void
    {
        foreach (Order::STATUSES as $status) {
            $row = $this->row();
            $row['status'] = $status;
            self::assertSame($status, Order::fromDatabaseRow($row)->status);
        }
    }

    public function testRejectsUnknownStatus(): void
    {
        $row = $this->row();
        $row['status'] = 'paid';
        $this->expectException(UnexpectedValueException::class);
        Order::fromDatabaseRow($row);
    }

    public function testRejectsInvalidUserId(): void
    {
        $row = $this->row();
        $row['user_id'] = '0';
        $this->expectException(UnexpectedValueException::class);
        Order::fromDatabaseRow($row);
    }

    public function testRejectsInvalidUuid(): void
    {
        $row = $this->row();
        $row['public_id'] = 'fake-id';
        $this->expectException(UnexpectedValueException::class);
        Order::fromDatabaseRow($row);
    }

    public function testRejectsFloatMoney(): void
    {
        $row = $this->row();
        $row['items_total'] = 123.45;
        $this->expectException(UnexpectedValueException::class);
        Order::fromDatabaseRow($row);
    }

    public function testRejectsNegativeMoney(): void
    {
        $row = $this->row();
        $row['shipping_fee'] = '-2.00';
        $this->expectException(UnexpectedValueException::class);
        Order::fromDatabaseRow($row);
    }

    public function testReservationExpiryAtBoundary(): void
    {
        $o = Order::fromDatabaseRow($this->row());
        $now = new DateTimeImmutable('2026-12-05 10:00:00.000000', new DateTimeZone('UTC'));
        self::assertTrue($o->reservationExpiredAt($now));
    }

    public function testNullExpiryIsAllowedBySchema(): void
    {
        $row = $this->row();
        $row['reservation_expires_at'] = null;
        $o = Order::fromDatabaseRow($row);
        self::assertNull($o->reservationExpiresAt);
    }

    public function testRejectsInvalidDate(): void
    {
        $row = $this->row();
        $row['reservation_expires_at'] = '2026-02-30 10:00:00';
        $this->expectException(UnexpectedValueException::class);
        Order::fromDatabaseRow($row);
    }
}
