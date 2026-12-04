<?php

declare(strict_types=1);

use App\Models\Store\OrderItem;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/app/Models/Store/OrderItem.php';

final class OrderItemModelTest extends TestCase
{
    private function row(): array
    {
        return [
            'id' => '41',
            'order_id' => '17',
            'variant_id' => '88',
            'product_name' => 'iPhone 15',
            'sku' => 'FT-IP15-PINK-256',
            'color_name' => 'Hồng',
            'storage_gb' => '256',
            'ram_gb' => '6',
            'quantity' => '2',
            'unit_price' => '17990000.00',
            'vat_rate' => '0.00',
            'vat_applicable' => '0',
            'line_tax' => '0.00',
            'line_total' => '35980000.00',
            'warranty_months' => '12',
            'warranty_terms' => null,
        ];
    }

    public function testSnapshotFromMysqlRow(): void
    {
        $item = OrderItem::fromDatabaseRow($this->row());
        self::assertSame('iPhone 15', $item->productName);
        self::assertSame(256, $item->storageGb);
        self::assertSame(2, $item->quantity);
        self::assertSame(1799000000, $item->unitPriceCents);
    }

    public function testLineTotalIsPreservedAsSnapshot(): void
    {
        $item = OrderItem::fromDatabaseRow($this->row());
        self::assertSame('35980000.00', $item->toSummaryArray()['line_total']);
        self::assertSame('Hồng', $item->toSummaryArray()['color_name']);
    }

    public function testColorCanBeNullAccordingToSchema(): void
    {
        $row = $this->row();
        $row['color_name'] = null;
        self::assertNull(OrderItem::fromDatabaseRow($row)->colorName);
    }

    public function testCanReadVatFlagAsOne(): void
    {
        $row = $this->row();
        $row['vat_applicable'] = '1';
        $row['vat_rate'] = '10.00';
        self::assertTrue(OrderItem::fromDatabaseRow($row)->vatApplicable);
    }

    public function testRejectsQuantityZero(): void
    {
        $row = $this->row();
        $row['quantity'] = '0';
        $this->expectException(UnexpectedValueException::class);
        OrderItem::fromDatabaseRow($row);
    }

    public function testRejectsQuantityAsFloat(): void
    {
        $row = $this->row();
        $row['quantity'] = 2.5;
        $this->expectException(UnexpectedValueException::class);
        OrderItem::fromDatabaseRow($row);
    }

    public function testRejectsNegativeMoney(): void
    {
        $row = $this->row();
        $row['unit_price'] = '-10.00';
        $this->expectException(UnexpectedValueException::class);
        OrderItem::fromDatabaseRow($row);
    }

    public function testRejectsOversizeDecimal(): void
    {
        $row = $this->row();
        $row['line_total'] = '9999999999999999.99';
        $this->expectException(UnexpectedValueException::class);
        OrderItem::fromDatabaseRow($row);
    }

    public function testRejectsMissingProductName(): void
    {
        $row = $this->row();
        $row['product_name'] = '  ';
        $this->expectException(UnexpectedValueException::class);
        OrderItem::fromDatabaseRow($row);
    }

    public function testRejectsInvalidVatFlag(): void
    {
        $row = $this->row();
        $row['vat_applicable'] = '2';
        $this->expectException(UnexpectedValueException::class);
        OrderItem::fromDatabaseRow($row);
    }

    public function testRejectsInvalidRam(): void
    {
        $row = $this->row();
        $row['ram_gb'] = '99999';
        $this->expectException(UnexpectedValueException::class);
        OrderItem::fromDatabaseRow($row);
    }

    public function testRejectsVatRateOver100(): void
    {
        $row = $this->row();
        $row['vat_rate'] = '101.00';
        $this->expectException(UnexpectedValueException::class);
        OrderItem::fromDatabaseRow($row);
    }
}
