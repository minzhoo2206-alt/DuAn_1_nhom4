<?php

declare(strict_types=1);

namespace Tests\Unit\Store;

use App\Models\Store\CartItem;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../app/Models/Store/CartItem.php';

final class CartItemModelTest extends TestCase
{
    public function testCreateValidItem(): void
    {
        $item = new CartItem(12, 2, 50);
        self::assertSame(12, $item->variantId());
        self::assertSame(2, $item->quantity());
        self::assertSame(50, $item->id());
    }

    public function testMapsPdoStringNumbers(): void
    {
        $item = CartItem::fromDatabaseRow(['cart_item_id' => '9', 'variant_id' => '13', 'quantity' => '3']);
        self::assertSame(['id' => 9, 'variant_id' => 13, 'quantity' => 3], $item->toArray());
    }

    public function testSupportsNewUnsavedItem(): void
    {
        self::assertNull(CartItem::fromDatabaseRow(['variant_id' => 13, 'quantity' => 1])->id());
    }

    public function testWithQuantityPreservesIdAndOriginal(): void
    {
        $original = new CartItem(2, 1, 7);
        $updated = $original->withQuantity(5);
        self::assertSame(1, $original->quantity());
        self::assertSame(5, $updated->quantity());
        self::assertSame(7, $updated->id());
    }

    public function testRejectsInvalidVariant(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CartItem(0, 1);
    }

    public function testRejectsZeroQuantity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CartItem(1, 0);
    }

    public function testRejectsMoreThanFive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CartItem(1, 6);
    }

    public function testRejectsNonnumericDatabaseQuantity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CartItem::fromDatabaseRow(['variant_id' => '12', 'quantity' => '2abc']);
    }

    public function testRejectsInvalidRowId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CartItem::fromDatabaseRow(['cart_item_id' => '-1', 'variant_id' => 12, 'quantity' => 1]);
    }
}
