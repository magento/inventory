<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventorySourceDeductionApi\Test\Integration\Model;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryApi\Test\Fixture\SourceItems as SourceItemsFixture;
use Magento\InventoryApi\Test\Fixture\Stock as StockFixture;
use Magento\InventoryApi\Test\Fixture\StockSourceLinks as StockSourceLinksFixture;
use Magento\InventorySalesApi\Api\GetProductSalableQtyInterface;
use Magento\InventorySalesApi\Test\Fixture\StockSalesChannels as StockSalesChannelsFixture;
use Magento\InventorySourceDeductionApi\Test\Fixture\SourceDeduction as SourceDeductionFixture;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SourceDeductionServiceTest extends TestCase
{
    private const STOCK_ITEM_DATA = [
        'qty' => 0.0,
        'is_in_stock' => false,
        'use_config_manage_stock' => false,
        'manage_stock' => true,
        'use_config_min_qty' => false,
        'min_qty' => 0.0,
        'use_config_backorders' => false,
        'backorders' => 0,
    ];

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[Config('cataloginventory/indexer/strategy', 'sync')]
    #[Config('cataloginventory/options/can_back_in_stock', 1, 'store', 'default')]
    #[DataFixture(
        ProductFixture::class,
        ['extension_attributes' => ['stock_item' => self::STOCK_ITEM_DATA]],
        'product'
    )]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(StockFixture::class, as: 'stock')]
    #[DataFixture(StockSourceLinksFixture::class, [
        ['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$'],
    ])]
    #[DataFixture(StockSalesChannelsFixture::class, [
        'stock_id' => '$stock.stock_id$',
        'sales_channels' => ['base'],
    ])]
    #[DataFixture(SourceItemsFixture::class, [
        ['sku' => '$product.sku$', 'source_code' => '$source.source_code$', 'quantity' => 2.0],
    ])]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => 2.0]],
    ], 'deduction')]
    public function testCustomSourceDepletionIsPersisted(): void
    {
        $state = $this->getState('deduction');
        self::assertSame(['quantity' => 0.0, 'status' => 0], $state['source']);
        self::assertSame(['quantity' => 0.0, 'is_salable' => false], $state['index']);
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[Config('cataloginventory/indexer/strategy', 'sync')]
    #[Config('cataloginventory/options/can_back_in_stock', 1, 'store', 'default')]
    #[DataFixture(ProductFixture::class, [
        'extension_attributes' => ['stock_item' => [...self::STOCK_ITEM_DATA, 'min_qty' => 5.0]],
    ], as: 'product')]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(SourceFixture::class, as: 'second_source')]
    #[DataFixture(StockFixture::class, as: 'stock')]
    #[DataFixture(StockSourceLinksFixture::class, [
        ['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$'],
        ['stock_id' => '$stock.stock_id$', 'source_code' => '$second_source.source_code$'],
    ])]
    #[DataFixture(StockSalesChannelsFixture::class, [
        'stock_id' => '$stock.stock_id$',
        'sales_channels' => ['base'],
    ])]
    #[DataFixture(SourceItemsFixture::class, [
        ['sku' => '$product.sku$', 'source_code' => '$source.source_code$', 'quantity' => 6.0],
        ['sku' => '$product.sku$', 'source_code' => '$second_source.source_code$', 'quantity' => 10.0],
    ])]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => 1.0]],
    ], as: 'deduction')]
    public function testPositiveThresholdDoesNotExcludeRemainingSourceQuantity(): void
    {
        $state = $this->getState('deduction');
        self::assertSame(['quantity' => 5.0, 'status' => 1], $state['source']);
        self::assertSame(['quantity' => 15.0, 'is_salable' => true], $state['index']);

        $fixtures = DataFixtureStorageManager::getStorage();
        $salableQty = Bootstrap::getObjectManager()->get(GetProductSalableQtyInterface::class)->execute(
            $fixtures->get('product')->getSku(),
            (int)$fixtures->get('stock')->getStockId()
        );
        self::assertSame(10.0, $salableQty);
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[Config('cataloginventory/indexer/strategy', 'sync')]
    #[Config('cataloginventory/options/can_back_in_stock', 0, 'store', 'default')]
    #[DataFixture(
        ProductFixture::class,
        ['extension_attributes' => ['stock_item' => self::STOCK_ITEM_DATA]],
        'product'
    )]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(StockFixture::class, as: 'stock')]
    #[DataFixture(StockSourceLinksFixture::class, [
        ['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$'],
    ])]
    #[DataFixture(StockSalesChannelsFixture::class, [
        'stock_id' => '$stock.stock_id$',
        'sales_channels' => ['base'],
    ])]
    #[DataFixture(SourceItemsFixture::class, [
        ['sku' => '$product.sku$', 'source_code' => '$source.source_code$', 'quantity' => 2.0],
    ])]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => 1.0]],
    ], 'deduction')]
    public function testPartialDeductionDoesNotCopyLegacyOutOfStock(): void
    {
        $state = $this->getState('deduction');
        self::assertSame(['qty' => 0.0, 'is_in_stock' => false], $state['legacy']);
        self::assertSame(['quantity' => 1.0, 'status' => 1], $state['source']);
        self::assertSame(['quantity' => 1.0, 'is_salable' => true], $state['index']);
    }

    #[AppIsolation(true)]
    #[Config('cataloginventory/indexer/strategy', 'sync')]
    #[Config('cataloginventory/options/can_back_in_stock', 1, 'store', 'default')]
    #[DataFixture(ProductFixture::class, [
        'extension_attributes' => [
            'stock_item' => [...self::STOCK_ITEM_DATA, 'qty' => 2.0, 'is_in_stock' => true],
        ],
    ], 'product')]
    #[DataFixture(SourceDeductionFixture::class, [
        'items' => [['sku' => '$product.sku$', 'qty' => 2.0]],
    ], 'deduction')]
    public function testDefaultSourceAndLegacyDepletionAreConsistent(): void
    {
        $state = $this->getState('deduction');
        self::assertSame(['quantity' => 0.0, 'status' => 0], $state['source']);
        self::assertSame(['qty' => 0.0, 'is_in_stock' => false], $state['legacy']);
        self::assertSame(['quantity' => 0.0, 'is_salable' => false], $state['index']);
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[Config('cataloginventory/indexer/strategy', 'sync')]
    #[Config('cataloginventory/options/can_back_in_stock', 1, 'store', 'default')]
    #[DataFixture(
        ProductFixture::class,
        ['extension_attributes' => ['stock_item' => self::STOCK_ITEM_DATA]],
        'product'
    )]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(StockFixture::class, as: 'stock')]
    #[DataFixture(StockSourceLinksFixture::class, [
        ['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$'],
    ])]
    #[DataFixture(StockSalesChannelsFixture::class, [
        'stock_id' => '$stock.stock_id$',
        'sales_channels' => ['base'],
    ])]
    #[DataFixture(SourceItemsFixture::class, [
        ['sku' => '$product.sku$', 'source_code' => '$source.source_code$', 'quantity' => 2.0],
    ])]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => 2.0]],
    ], 'deduction')]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => -2.0]],
        'event_type' => 'creditmemo_created',
    ], 'return')]
    public function testReturnedQuantityReactivatesDepletedSource(): void
    {
        self::assertSame(['quantity' => 0.0, 'status' => 0], $this->getState('deduction')['source']);
        $state = $this->getState('return');
        self::assertSame(['quantity' => 2.0, 'status' => 1], $state['source']);
        self::assertSame(['quantity' => 2.0, 'is_salable' => true], $state['index']);
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[Config('cataloginventory/indexer/strategy', 'sync')]
    #[Config('cataloginventory/options/can_back_in_stock', 0, 'store', 'default')]
    #[DataFixture(
        ProductFixture::class,
        ['extension_attributes' => ['stock_item' => self::STOCK_ITEM_DATA]],
        'product'
    )]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(StockFixture::class, as: 'stock')]
    #[DataFixture(StockSourceLinksFixture::class, [
        ['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$'],
    ])]
    #[DataFixture(StockSalesChannelsFixture::class, [
        'stock_id' => '$stock.stock_id$',
        'sales_channels' => ['base'],
    ])]
    #[DataFixture(SourceItemsFixture::class, [
        ['sku' => '$product.sku$', 'source_code' => '$source.source_code$', 'quantity' => 2.0],
    ])]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => 2.0]],
    ], 'deduction')]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => -2.0]],
        'event_type' => 'creditmemo_created',
    ], 'return')]
    public function testReturnHonorsDisabledBackInStockPolicy(): void
    {
        self::assertSame(['quantity' => 0.0, 'status' => 0], $this->getState('deduction')['source']);
        $state = $this->getState('return');
        self::assertSame(['quantity' => 2.0, 'status' => 0], $state['source']);
        self::assertSame(['quantity' => 0.0, 'is_salable' => false], $state['index']);
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[Config('cataloginventory/indexer/strategy', 'sync')]
    #[Config('cataloginventory/options/can_back_in_stock', 1, 'store', 'default')]
    #[DataFixture(ProductFixture::class, [
        'extension_attributes' => ['stock_item' => [...self::STOCK_ITEM_DATA, 'backorders' => 1]],
    ], 'product')]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(StockFixture::class, as: 'stock')]
    #[DataFixture(StockSourceLinksFixture::class, [
        ['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$'],
    ])]
    #[DataFixture(StockSalesChannelsFixture::class, [
        'stock_id' => '$stock.stock_id$',
        'sales_channels' => ['base'],
    ])]
    #[DataFixture(SourceItemsFixture::class, [
        ['sku' => '$product.sku$', 'source_code' => '$source.source_code$', 'quantity' => 2.0],
    ])]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => 2.0]],
    ], 'deduction')]
    public function testBackordersKeepCustomSourceAvailable(): void
    {
        $state = $this->getState('deduction');
        self::assertSame(['quantity' => 0.0, 'status' => 1], $state['source']);
        self::assertSame(['quantity' => 0.0, 'is_salable' => true], $state['index']);
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[Config('cataloginventory/indexer/strategy', 'sync')]
    #[Config('cataloginventory/options/can_back_in_stock', 1, 'store', 'default')]
    #[DataFixture(
        ProductFixture::class,
        ['extension_attributes' => ['stock_item' => self::STOCK_ITEM_DATA]],
        'product'
    )]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(StockFixture::class, as: 'stock')]
    #[DataFixture(StockSourceLinksFixture::class, [
        ['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$'],
    ])]
    #[DataFixture(StockSalesChannelsFixture::class, [
        'stock_id' => '$stock.stock_id$',
        'sales_channels' => ['base'],
    ])]
    #[DataFixture(SourceItemsFixture::class, [
        ['sku' => '$product.sku$', 'source_code' => '$source.source_code$', 'quantity' => 2.0, 'status' => 0],
    ])]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => 1.0]],
    ], 'deduction')]
    public function testDeductionDoesNotReactivateDisabledSource(): void
    {
        $state = $this->getState('deduction');
        self::assertSame(['quantity' => 1.0, 'status' => 0], $state['source']);
        self::assertSame(['quantity' => 0.0, 'is_salable' => false], $state['index']);
    }

    #[DbIsolation(false)]
    #[AppIsolation(true)]
    #[Config('cataloginventory/indexer/strategy', 'sync')]
    #[Config('cataloginventory/options/can_back_in_stock', 1, 'store', 'default')]
    #[DataFixture(ProductFixture::class, [
        'extension_attributes' => ['stock_item' => [...self::STOCK_ITEM_DATA, 'manage_stock' => false]],
    ], 'product')]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(StockFixture::class, as: 'stock')]
    #[DataFixture(StockSourceLinksFixture::class, [
        ['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$'],
    ])]
    #[DataFixture(StockSalesChannelsFixture::class, [
        'stock_id' => '$stock.stock_id$',
        'sales_channels' => ['base'],
    ])]
    #[DataFixture(SourceItemsFixture::class, [
        ['sku' => '$product.sku$', 'source_code' => '$source.source_code$', 'quantity' => 2.0],
    ])]
    #[DataFixture(SourceDeductionFixture::class, [
        'source_code' => '$source.source_code$',
        'items' => [['sku' => '$product.sku$', 'qty' => 2.0]],
    ], 'deduction')]
    public function testUnmanagedStockIsNotDeducted(): void
    {
        self::assertSame(['quantity' => 2.0, 'status' => 1], $this->getState('deduction')['source']);
    }

    private function getState(string $fixtureName): array
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $sku = $fixtures->get('product')->getSku();
        return $fixtures->get($fixtureName)->getData('states')[$sku];
    }
}
