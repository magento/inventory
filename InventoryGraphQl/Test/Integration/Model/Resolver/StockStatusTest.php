<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryGraphQl\Test\Integration\Model\Resolver;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\CatalogGraphQl\Model\Resolver\Products;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\Framework\GraphQl\Schema\SchemaGenerator;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\GraphQl\Model\Query\ContextFactory;
use Magento\InventoryGraphQl\Model\Resolver\StockStatus;
use Magento\InventoryGraphQl\Model\Resolver\StockStatusProvider;
use Magento\InventorySalesApi\Api\AreProductsSalableInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[AppArea('graphql')]
#[AppIsolation(true)]
class StockStatusTest extends TestCase
{
    /**
     * @param string[][] $expectedBatches
     */
    #[DataFixture(ProductFixture::class, ['sku' => 'simple-in'], 'simple_in')]
    #[DataFixture(
        ProductFixture::class,
        ['sku' => 'simple-out', 'stock_item' => ['is_in_stock' => false, 'qty' => 0]],
        'simple_out'
    )]
    #[DataFixture(ProductFixture::class, ['sku' => 'virtual-in', 'type_id' => 'virtual'], 'virtual_in')]
    #[DataFixture(
        ProductFixture::class,
        ['sku' => 'virtual-out', 'type_id' => 'virtual', 'stock_item' => ['is_in_stock' => false, 'qty' => 0]],
        'virtual_out'
    )]
    #[DataProvider('batchProvider')]
    public function testSchemaBatchesStockStatus(array $expectedBatches): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(IndexerRegistry::class)->get('cataloginventory_stock')->reindexAll();
        $fixtures = DataFixtureStorageManager::getStorage();
        $items = [];
        $expected = [];
        foreach ($expectedBatches as $batch) {
            foreach ($batch as $sku) {
                /** @var Product $product */
                $product = $fixtures->get(str_replace('-', '_', $sku));
                $items[] = ['model' => $product, 'sku' => $sku, 'type_id' => $product->getTypeId()];
                $expected[$sku] = str_ends_with($sku, '-in') ? 'IN_STOCK' : 'OUT_OF_STOCK';
            }
        }

        // Isolate stock-status calls from search and other product-list retrieval work.
        $products = $this->createStub(Products::class);
        $products->method('resolve')->willReturn(['items' => $items]);
        $objectManager->addSharedInstance($products, Products::class, true);
        $salability = $objectManager->get(AreProductsSalableInterface::class);
        $calls = [];
        $spy = $this->createMock(AreProductsSalableInterface::class);
        $spy->expects($this->exactly(count($expectedBatches)))
            ->method('execute')
            ->willReturnCallback(function (array $skus, int $stockId) use (&$calls, $salability): array {
                $calls[] = $skus;
                return $salability->execute($skus, $stockId);
            });
        $objectManager->addSharedInstance($spy, AreProductsSalableInterface::class, true);
        $objectManager->removeSharedInstance(StockStatus::class, true);
        $objectManager->removeSharedInstance(StockStatusProvider::class, true);

        try {
            $query = '{ products { items { sku stock_status } } }';
            $response = $objectManager->get(QueryProcessor::class)->process(
                $objectManager->get(SchemaGenerator::class)->generate(),
                $query,
                $objectManager->get(ContextFactory::class)->create()
            );

            $this->assertArrayNotHasKey('errors', $response);
            $this->assertSame($expected, array_column($response['data']['products']['items'], 'stock_status', 'sku'));
            foreach ($calls as &$call) {
                sort($call);
            }
            unset($call);
            foreach ($expectedBatches as &$batch) {
                sort($batch);
            }
            unset($batch);
            sort($calls);
            sort($expectedBatches);
            $this->assertSame($expectedBatches, $calls);
        } finally {
            $objectManager->removeSharedInstance(Products::class, true);
            $objectManager->removeSharedInstance(StockStatus::class, true);
            $objectManager->removeSharedInstance(StockStatusProvider::class, true);
            $objectManager->addSharedInstance($salability, AreProductsSalableInterface::class, true);
        }
    }

    public static function batchProvider(): array
    {
        return [
            'one simple-product field batch' => [[['simple-in', 'simple-out']]],
            'separate batches for simple and virtual fields' => [[
                ['simple-in', 'simple-out'],
                ['virtual-in', 'virtual-out'],
            ]],
        ];
    }
}
