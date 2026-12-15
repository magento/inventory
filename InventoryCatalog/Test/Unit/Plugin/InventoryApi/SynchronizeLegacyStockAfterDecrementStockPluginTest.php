<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Unit\Plugin\InventoryApi;

use Magento\CatalogInventory\Api\Data\StockItemCollectionInterface;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockItemCriteriaInterface;
use Magento\CatalogInventory\Api\StockItemCriteriaInterfaceFactory;
use Magento\CatalogInventory\Api\StockItemRepositoryInterface;
use Magento\CatalogInventory\Model\Indexer\Stock\Processor;
use Magento\CatalogInventory\Model\Spi\StockStateProviderInterface;
use Magento\CatalogInventory\Model\Stock;
use Magento\Inventory\Model\SourceItem\Command\DecrementSourceItemQty;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryCatalog\Model\ResourceModel\DecrementQtyForLegacyStock;
use Magento\InventoryCatalog\Model\ResourceModel\SetDataToLegacyStockStatus;
use Magento\InventoryCatalog\Plugin\InventoryApi\SynchronizeLegacyStockAfterDecrementStockPlugin;
use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;
use Magento\InventoryCatalogApi\Model\GetProductIdsBySkusInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SynchronizeLegacyStockAfterDecrementStockPluginTest extends TestCase
{
    /**
     * @var DecrementSourceItemQty&Stub
     */
    private $subjectMock;

    /**
     * @var SourceItemInterface|MockObject
     */
    private $sourceItemMock;

    /**
     * @var SynchronizeLegacyStockAfterDecrementStockPlugin
     */
    private $plugin;

    /**
     * @var DecrementQtyForLegacyStock&Stub
     */
    private $decrementQuantityForLegacyCatalogInventoryMock;

    /**
     * @var GetProductIdsBySkusInterface|MockObject
     */
    private $getProductIdsBySkusMock;

    /**
     * @var Processor|MockObject
     */
    private $indexerProcessorMock;

    /**
     * @var SetDataToLegacyStockStatus|MockObject
     */
    private $setDataToLegacyStockStatusMock;

    /**
     * @var StockItemCriteriaInterfaceFactory&Stub
     */
    private $legacyStockItemCriteriaFactoryMock;

    /**
     * @var StockItemRepositoryInterface&Stub
     */
    private $legacyStockItemRepositoryMock;

    /**
     * @var StockStateProviderInterface|MockObject
     */
    private $stockStateProviderMock;

    /**
     * @var DefaultSourceProviderInterface|MockObject
     */
    private $defaultSourceProviderMock;

    public function setUp(): void
    {
        $this->subjectMock = $this->createStub(DecrementSourceItemQty::class);
        $this->sourceItemMock = $this->createMock(SourceItemInterface::class);
        $this->decrementQuantityForLegacyCatalogInventoryMock = $this->createStub(DecrementQtyForLegacyStock::class);
        $this->getProductIdsBySkusMock = $this->createMock(GetProductIdsBySkusInterface::class);
        $this->indexerProcessorMock = $this->createMock(Processor::class);
        $this->setDataToLegacyStockStatusMock = $this->createMock(SetDataToLegacyStockStatus::class);
        $this->legacyStockItemCriteriaFactoryMock = $this->createStub(StockItemCriteriaInterfaceFactory::class);
        $this->legacyStockItemRepositoryMock = $this->createStub(StockItemRepositoryInterface::class);
        $this->stockStateProviderMock = $this->createMock(StockStateProviderInterface::class);
        $this->defaultSourceProviderMock = $this->createMock(DefaultSourceProviderInterface::class);

        $this->plugin = new SynchronizeLegacyStockAfterDecrementStockPlugin(
            $this->decrementQuantityForLegacyCatalogInventoryMock,
            $this->getProductIdsBySkusMock,
            $this->indexerProcessorMock,
            $this->setDataToLegacyStockStatusMock,
            $this->legacyStockItemCriteriaFactoryMock,
            $this->legacyStockItemRepositoryMock,
            $this->stockStateProviderMock,
            $this->defaultSourceProviderMock
        );
    }

    /**
     * Test to verify the change in salable quantity for `default` stock
     *
     * @param $sourceCode
     * @param $productId
     * @param $itemSku
     * @param $qty
     * @param $stockStatus
     * @return void
     */
    #[DataProvider('getDataProvider')]
    public function testAfterExecute(
        $sourceCode,
        $productId,
        $itemSku,
        $qty,
        $stockStatus,
        bool $usePersistedState = false
    ): void {
        $defaultSourceCode = 'default';
        $this->defaultSourceProviderMock->expects($this->atLeastOnce())->method('getCode')
            ->willReturn($defaultSourceCode);
        $this->sourceItemMock->method('getSku')->willReturn($itemSku);
        $this->sourceItemMock->expects($this->atLeastOnce())->method('getSourceCode')->willReturn($sourceCode);
        $this->sourceItemMock->method('getQuantity')->willReturn((float)$qty);
        $this->sourceItemMock->method('getStatus')->willReturn($stockStatus);

        if ($sourceCode !== $defaultSourceCode) {
            $this->sourceItemMock->expects($this->any())->method('getSku')->willReturn($itemSku);
            $this->getProductIdsBySkusMock->expects($this->never())->method('execute');
            $this->indexerProcessorMock->expects($this->never())->method('reindexList');
            $this->setDataToLegacyStockStatusMock->expects($this->never())->method('execute');
            $this->stockStateProviderMock->expects($this->never())->method('verifyStock');
        } else {
            $this->configureDefaultStock($productId, $itemSku, $qty, $stockStatus, $usePersistedState);
        }

        $sourceItemDecrementData[] = [
            'source_item' => $this->sourceItemMock,
            'qty_to_decrement' => $qty
        ];
        if ($usePersistedState) {
            $sourceItemDecrementData[0]['stock_status_configuration'] = [
                'min_qty' => 0.0,
                'backorders' => false,
                'can_back_in_stock' => true,
            ];
        }
        $this->plugin->afterExecute($this->subjectMock, null, $sourceItemDecrementData);
    }

    /**
     * @return array[]
     */
    public static function getDataProvider(): array
    {
        return [
            ['default', 1, 'SKU-1', 1.0, 1],
            ['custom_source', 1, 'SKU-1', 1.0, 0],
            ['default', 1, 'SKU-1', 1.0, 1, true],
        ];
    }

    private function configureDefaultStock(
        int $productId,
        string $itemSku,
        float $qty,
        int $stockStatus,
        bool $usePersistedState
    ): void {
        $this->sourceItemMock->expects($this->exactly(2))->method('getSku')->willReturn($itemSku);
        $this->getProductIdsBySkusMock->expects($this->once())->method('execute')->with([$itemSku])
            ->willReturn([$itemSku => $productId]);
        $expectedQty = $usePersistedState ? 0.0 : $qty;
        $expectedStatus = $usePersistedState ? 0 : $stockStatus;
        $stockItem = $this->createMock(StockItemInterface::class);
        $stockItem->method('getQty')->willReturn($expectedQty);
        $stockItem->method('getIsInStock')->willReturn((bool)$expectedStatus);
        $stockItem->expects($this->once())->method('getManageStock')->willReturn(true);
        $stockItem->expects($this->once())->method('setIsInStock')->with($expectedStatus)
            ->willReturn($expectedStatus);
        $stockItem->expects($this->once())->method('setQty')->with($expectedQty)->willReturn($expectedQty);
        $this->sourceItemMock->expects($usePersistedState ? $this->never() : $this->atLeastOnce())
            ->method('getQuantity')->willReturn($qty);
        if ($usePersistedState) {
            $this->sourceItemMock->expects($this->never())->method('getStatus');
        }
        $collection = $this->createConfiguredMock(StockItemCollectionInterface::class, ['getItems' => [$stockItem]]);
        $collection->expects($this->once())->method('getTotalCount')->willReturn(1);
        $this->legacyStockItemRepositoryMock->method('getList')->willReturn($collection);
        $this->legacyStockItemCriteriaFactoryMock->method('create')
            ->willReturn($this->getStockItemCriteria($productId));
        $this->stockStateProviderMock->expects($this->once())->method('verifyStock')->with($stockItem)
            ->willReturn(true);
        $this->setDataToLegacyStockStatusMock->expects($this->once())->method('execute')
            ->with($itemSku, $expectedQty, $expectedStatus)->willReturnSelf();
        $this->indexerProcessorMock->expects($this->once())->method('reindexList')->with([$productId])
            ->willReturnSelf();
    }

    private function getStockItemCriteria(int $productId): StockItemCriteriaInterface
    {
        $criteria = $this->createMock(StockItemCriteriaInterface::class);
        $filters = [
            [StockItemInterface::PRODUCT_ID, StockItemInterface::PRODUCT_ID, $productId],
            [StockItemInterface::STOCK_ID, StockItemInterface::STOCK_ID, Stock::DEFAULT_STOCK_ID],
        ];
        $criteria->expects($this->exactly(2))->method('addFilter')->willReturnCallback(
            function ($name, $field, $value) use ($criteria, &$filters) {
                self::assertSame(array_shift($filters), [$name, $field, $value]);
                return $criteria;
            }
        );
        return $criteria;
    }
}
