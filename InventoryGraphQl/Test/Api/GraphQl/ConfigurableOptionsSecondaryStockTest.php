<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryGraphQl\Test\Api\GraphQl;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\CatalogInventory\Model\Configuration;
use Magento\ConfigurableProduct\Test\Fixture\Attribute as AttributeFixture;
use Magento\ConfigurableProduct\Test\Fixture\Product as ConfigurableProductFixture;
use Magento\Indexer\Model\Processor;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryApi\Test\Fixture\SourceItems as SourceItemsFixture;
use Magento\InventoryApi\Test\Fixture\Stock as StockFixture;
use Magento\InventoryApi\Test\Fixture\StockSourceLinks as StockSourceLinksFixture;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventorySalesApi\Api\IsProductSalableInterface;
use Magento\InventorySalesApi\Test\Fixture\StockSalesChannels as StockSalesChannelsFixture;
use Magento\Store\Test\Fixture\Group as StoreGroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\GraphQlAbstract;

#[
    AppIsolation(true),
    DbIsolation(false),
    DataFixture(WebsiteFixture::class, as: 'website'),
    DataFixture(StoreGroupFixture::class, ['website_id' => '$website.id$'], 'group'),
    DataFixture(StoreFixture::class, ['store_group_id' => '$group.id$'], 'store'),
    DataFixture(SourceFixture::class, as: 'source'),
    DataFixture(StockFixture::class, as: 'stock'),
    DataFixture(
        StockSourceLinksFixture::class,
        [['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$']]
    ),
    DataFixture(
        StockSalesChannelsFixture::class,
        ['stock_id' => '$stock.stock_id$', 'sales_channels' => ['$website.code$']]
    ),
    DataFixture(AttributeFixture::class, ['options' => ['secondary', 'default']], 'attribute'),
    DataFixture(
        ProductFixture::class,
        ['website_ids' => [1, '$website.id$'], 'stock_item' => ['is_in_stock' => false, 'qty' => 0]],
        'secondary_child'
    ),
    DataFixture(ProductFixture::class, ['website_ids' => [1, '$website.id$']], 'default_child'),
    DataFixture(
        ConfigurableProductFixture::class,
        [
            'website_ids' => [1, '$website.id$'],
            '_options' => ['$attribute$'],
            '_links' => ['$secondary_child$', '$default_child$']
        ],
        'configurable'
    ),
    DataFixture(
        SourceItemsFixture::class,
        [
            ['sku' => '$secondary_child.sku$', 'source_code' => '$source.source_code$', 'quantity' => 10],
            ['sku' => '$default_child.sku$', 'source_code' => '$source.source_code$', 'quantity' => 0, 'status' => 0]
        ]
    )
]
class ConfigurableOptionsSecondaryStockTest extends GraphQlAbstract
{
    #[Config(Configuration::XML_PATH_SHOW_OUT_OF_STOCK, 0)]
    public function testOptionsUseWebsiteStock(): void
    {
        $this->assertOptionLabels(['secondary']);
    }

    #[Config(Configuration::XML_PATH_SHOW_OUT_OF_STOCK, 1)]
    public function testShowOutOfStockIncludesBothOptions(): void
    {
        $this->assertOptionLabels(['secondary', 'default']);
    }

    private function assertOptionLabels(array $expectedLabels): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $fixtures = DataFixtureStorageManager::getStorage();
        $objectManager->get(Processor::class)->reindexAll();
        $isSalable = $objectManager->get(IsProductSalableInterface::class);
        $defaultStockId = $objectManager->get(DefaultStockProviderInterface::class)->getId();
        $stockId = (int) $fixtures->get('stock')->getStockId();
        $secondarySku = $fixtures->get('secondary_child')->getSku();
        $defaultSku = $fixtures->get('default_child')->getSku();
        $this->assertFalse($isSalable->execute($secondarySku, $defaultStockId));
        $this->assertTrue($isSalable->execute($secondarySku, $stockId));
        $this->assertTrue($isSalable->execute($defaultSku, $defaultStockId));
        $this->assertFalse($isSalable->execute($defaultSku, $stockId));

        $sku = $fixtures->get('configurable')->getSku();
        $query = <<<QUERY
        {
          products(filter: {sku: {eq: "$sku"}}) {
            items {
              ... on ConfigurableProduct {
                configurable_options {
                  values { label }
                }
              }
            }
          }
        }
        QUERY;
        $response = $this->graphQlQuery($query, [], '', ['Store' => $fixtures->get('store')->getCode()]);
        $this->assertCount(1, $response['products']['items']);
        $options = $response['products']['items'][0]['configurable_options'];
        $this->assertCount(1, $options);
        $this->assertEqualsCanonicalizing($expectedLabels, array_column($options[0]['values'], 'label'));
    }
}
