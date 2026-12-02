<?php

declare(strict_types=1);

use App\Models\Store\Product;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../app/Models/Store/Product.php';

final class ProductModelTest extends TestCase
{
    /** @return array<string, mixed> */
    private function row(): array
    {
        return [
            'id' => '15',
            'name' => 'Điện thoại FOURTECH Demo',
            'slug' => 'dien-thoai-fourtech-demo',
            'description' => null,
            'brand_name' => 'Apple',
            'category_name' => 'Điện thoại',
            'thumbnail_key' => 'demo/phone.svg',
            'min_price' => '5990000.00',
            'max_price' => '12990000.00',
        ];
    }

    public function testCanMapCatalogRowWithoutChangingContract(): void
    {
        $model = Product::fromCatalogRow($this->row());
        self::assertSame(15, $model->id);
        self::assertSame('dien-thoai-fourtech-demo', $model->slug);
        self::assertSame('5990000.00', $model->minPrice);
        self::assertSame('12990000.00', $model->maxPrice);
        $expected = $this->row();
        $expected['id'] = 15;
        $expected['available'] = null;
        self::assertSame($expected, $model->toCatalogArray());
        self::assertNull($model->toCatalogArray()['available']);
    }

    public function testMoneyUsesExactIntegerCentsNotFloat(): void
    {
        $row = $this->row();
        $row['min_price'] = '0.01';
        $row['max_price'] = '9999999999999.99';
        $model = Product::fromCatalogRow($row);
        self::assertSame(1, $model->minimumPriceCents());
        self::assertSame(999999999999999, $model->maximumPriceCents());
        self::assertTrue($model->hasPrice());
    }

    public function testEqualPriceIsValid(): void
    {
        $row = $this->row();
        $row['min_price'] = '7990000.00';
        $row['max_price'] = '7990000.00';
        self::assertSame(799000000, Product::fromCatalogRow($row)->minimumPriceCents());
    }

    public function testNoPublishedPriceIsRepresentedAsUnknown(): void
    {
        $row = $this->row();
        $row['min_price'] = null;
        $row['max_price'] = null;
        $model = Product::fromCatalogRow($row);
        self::assertFalse($model->hasPrice());
        self::assertNull($model->minimumPriceCents());
        self::assertNull($model->toCatalogArray()['min_price']);
    }

    public function testRejectsInvalidId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Product::fromCatalogRow(array_replace($this->row(), ['id' => '0']));
    }

    public function testRejectsBlankName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Product::fromCatalogRow(array_replace($this->row(), ['name' => ' ']));
    }

    public function testRejectsInvalidSlug(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Product::fromCatalogRow(array_replace($this->row(), ['slug' => 'Dien Thoai']));
    }

    public function testRejectsInvertedPriceRange(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Product::fromCatalogRow(array_replace($this->row(), ['min_price' => '100.00', 'max_price' => '99.99']));
    }

    public function testRejectsOnlyOnePrice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Product::fromCatalogRow(array_replace($this->row(), ['max_price' => null]));
    }

    public function testRejectsNegativePrice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Product::fromCatalogRow(array_replace($this->row(), ['min_price' => '-1.00']));
    }

    public function testRejectsFloatingPointPriceToAvoidPrecisionLoss(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Product::fromCatalogRow(array_replace($this->row(), ['min_price' => 12.34]));
    }
}
