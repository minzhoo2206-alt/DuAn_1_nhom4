<?php

declare(strict_types=1);

namespace Tests\Unit\Store;

use App\Models\Store\Cart;
use App\Models\Store\CartItem;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../app/Models/Store/CartItem.php';
require_once __DIR__ . '/../../../app/Models/Store/Cart.php';

final class CartModelTest extends TestCase
{
    public function testEmptyCartBelongsToUser(): void
    {
        $cart = new Cart(7);
        self::assertSame(7, $cart->userId());
        self::assertTrue($cart->isEmpty());
        self::assertSame(0, $cart->totalQuantity());
        self::assertSame(0, $cart->distinctItemCount());
    }

    public function testAddSingleVariant(): void
    {
        $cart = (new Cart(7))->add(10, 2);
        self::assertSame(2, $cart->quantityOf(10));
        self::assertSame(1, $cart->distinctItemCount());
    }

    public function testAddingExistingVariantMergesQuantity(): void
    {
        $cart = (new Cart(7))->add(10, 2)->add(10, 3);
        self::assertSame(5, $cart->quantityOf(10));
        self::assertSame(1, $cart->distinctItemCount());
    }

    public function testSetQuantityUpdatesAndZeroRemoves(): void
    {
        $cart = (new Cart(7))->add(10, 1)->add(20, 2);
        $changed = $cart->setQuantity(10, 4);
        self::assertSame(6, $changed->totalQuantity());
        self::assertSame(2, $changed->distinctItemCount());
        $removed = $changed->setQuantity(10, 0);
        self::assertSame(0, $removed->quantityOf(10));
        self::assertSame(2, $removed->totalQuantity());
    }

    public function testRemoveUnknownVariantDoesNothing(): void
    {
        $cart = (new Cart(7))->add(10, 1);
        self::assertSame(1, $cart->remove(99)->totalQuantity());
    }

    public function testOperationsDoNotChangeOriginalCart(): void
    {
        $original = new Cart(7);
        $modified = $original->add(10, 1);
        self::assertTrue($original->isEmpty());
        self::assertFalse($modified->isEmpty());
    }

    public function testReadDatabaseRowsWithPdoStrings(): void
    {
        $cart = Cart::fromDatabaseRows(7, [
            ['cart_item_id' => '1', 'variant_id' => '10', 'quantity' => '2'],
            ['cart_item_id' => '2', 'variant_id' => '20', 'quantity' => '1'],
        ], 8);
        self::assertSame(8, $cart->id());
        self::assertSame(3, $cart->totalQuantity());
        self::assertSame(2, count($cart->toArray()['items']));
    }

    public function testRejectsDuplicateVariantInRows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Cart(7, [new CartItem(10, 1), new CartItem(10, 2)]);
    }

    public function testRejectsInvalidUser(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Cart(0);
    }

    public function testRejectsInvalidItemType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Cart(7, [new \stdClass()]);
    }

    public function testRejectsAddingMoreThanFiveInTotalForVariant(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Cart(7))->add(10, 4)->add(10, 2);
    }

    public function testRejectsNegativeQuantity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Cart(7))->setQuantity(10, -1);
    }

    public function testRejectsBadVariantId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Cart(7))->add(0, 1);
    }

    public function testDoesNotContainClientPrices(): void
    {
        $data = (new Cart(7))->add(10, 1)->toArray();
        self::assertArrayNotHasKey('price', $data);
        self::assertArrayNotHasKey('unit_price', $data['items'][0]);
        self::assertArrayNotHasKey('line_total', $data['items'][0]);
    }
}
