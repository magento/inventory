<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Test\Integration\Model\ResourceModel\SourceItem;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Inventory\Model\ResourceModel\SourceItem\DecrementQtyForMultipleSourceItem;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\GetSourceItemsBySkuInterface;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryApi\Test\Fixture\SourceItem as SourceItemFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DecrementQtyForMultipleSourceItemTest extends TestCase
{
    /**
     * @var DecrementQtyForMultipleSourceItem
     */
    private $decrementQtyForMultipleSourceItem;

    /**
     * @var GetSourceItemsBySkuInterface
     */
    private $getSourceItemBySku;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->decrementQtyForMultipleSourceItem = $objectManager->get(DecrementQtyForMultipleSourceItem::class);
        $this->getSourceItemBySku = $objectManager->get(GetSourceItemsBySkuInterface::class);
    }

    /**
     * @magentoDataFixture Magento_InventoryApi::Test/_files/sources.php
     * @magentoDataFixture Magento_InventoryApi::Test/_files/products.php
     * @magentoDataFixture Magento_InventoryApi::Test/_files/source_items.php
     */
    public function testExecute()
    {
        //Assert quantity of source item before decrement
        $this->assertSourceItemQuantity(5.5, 5);

        $firstSourceItem = current($this->getSourceItemBySku->execute('SKU-1'));
        $secondSourceItem = current($this->getSourceItemBySku->execute('SKU-2'));
        $decrementItems = [
            [
                'source_item' => $firstSourceItem,
                'qty_to_decrement' => 1
            ],
            [
                'source_item' => $secondSourceItem,
                'qty_to_decrement' => 2
            ]
        ];
        $this->decrementQtyForMultipleSourceItem->execute($decrementItems);

        //Assert quantity of source item after decrement
        $this->assertSourceItemQuantity(4.5, 3);
    }

    /**
     * Both deductions carry snapshots taken before either database update.
     */
    #[DataFixture(ProductFixture::class, as: 'product')]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(SourceItemFixture::class, [
        'sku' => '$product.sku$',
        'source_code' => '$source.source_code$',
        'quantity' => 2.0,
    ])]
    public function testDepletionWithStaleSourceItemsMarksSourceOutOfStock(): void
    {
        $initialSourceItem = $this->getSourceItem();
        $sourceItems = [clone $initialSourceItem, clone $initialSourceItem];
        foreach ($sourceItems as $sourceItem) {
            $sourceItem->setQuantity(1.0);
            $this->decrementQtyForMultipleSourceItem->execute([
                $this->getDecrementData($sourceItem, 1.0),
            ]);
        }

        $this->assertSourceItemState(0.0, SourceItemInterface::STATUS_OUT_OF_STOCK);
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(SourceItemFixture::class, [
        'sku' => '$product.sku$',
        'source_code' => '$source.source_code$',
        'quantity' => 2.0,
    ])]
    #[DataProvider('statusDataProvider')]
    public function testStatusUsesPersistedQuantity(
        array $deductions,
        float $minQty,
        bool $backorders,
        float $expectedQty,
        int $expectedStatus
    ): void {
        $initialSourceItem = $this->getSourceItem();
        $decrementItems = [];
        foreach ($deductions as [$qty, $status]) {
            $sourceItem = clone $initialSourceItem;
            $sourceItem->setQuantity($initialSourceItem->getQuantity() - $qty);
            $sourceItem->setStatus($status);
            $decrementItems[] = $this->getDecrementData($sourceItem, $qty, $minQty, $backorders);
        }

        $this->decrementQtyForMultipleSourceItem->execute($decrementItems);
        $this->assertSourceItemState($expectedQty, $expectedStatus);
    }

    /**
     * @return array
     */
    public static function statusDataProvider(): array
    {
        return [
            'depleted source' => [[[2.0, 0]], 0.0, false, 0.0, 0],
            'remaining stock' => [[[1.0, 1]], 0.0, false, 1.0, 1],
            'backorders keep source available' => [[[2.0, 1]], 0.0, true, 0.0, 1],
            'positive threshold' => [[[1.0, 0]], 1.0, false, 1.0, 0],
            'negative threshold is not zero' => [[[2.0, 1]], -1.0, false, 0.0, 1],
            'fractional deductions from stale snapshots' => [
                [[1.7, 1], [0.1, 1], [0.2, 1]],
                0.0,
                false,
                0.0,
                0,
            ],
        ];
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(SourceItemFixture::class, [
        'sku' => '$product.sku$',
        'source_code' => '$source.source_code$',
        'quantity' => 0.0,
        'status' => SourceItemInterface::STATUS_OUT_OF_STOCK,
    ])]
    #[DataProvider('returnDataProvider')]
    public function testReturnHonorsBackInStockPolicy(bool $canBackInStock, int $expectedStatus): void
    {
        $sourceItem = $this->getSourceItem();
        $sourceItem->setQuantity(2.0);
        $sourceItem->setStatus($expectedStatus);
        $decrementData = $this->getDecrementData($sourceItem, -2.0);
        $decrementData['stock_status_configuration']['can_back_in_stock'] = $canBackInStock;

        $this->decrementQtyForMultipleSourceItem->execute([$decrementData]);
        $this->assertSourceItemState(2.0, $expectedStatus);
    }

    /**
     * @return array
     */
    public static function returnDataProvider(): array
    {
        return [
            'automatic back in stock enabled' => [true, SourceItemInterface::STATUS_IN_STOCK],
            'automatic back in stock disabled' => [false, SourceItemInterface::STATUS_OUT_OF_STOCK],
        ];
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(SourceItemFixture::class, [
        'sku' => '$product.sku$',
        'source_code' => '$source.source_code$',
        'quantity' => 2.0,
    ])]
    public function testConcurrentManualOutOfStockIsPreserved(): void
    {
        $sourceItem = $this->getSourceItem();
        $manualUpdate = clone $sourceItem;
        $manualUpdate->setStatus(SourceItemInterface::STATUS_OUT_OF_STOCK);
        Bootstrap::getObjectManager()->get(SourceItemsSaveInterface::class)->execute([$manualUpdate]);
        $sourceItem->setQuantity(1.0);

        $this->decrementQtyForMultipleSourceItem->execute([$this->getDecrementData($sourceItem, 1.0)]);
        $this->assertSourceItemState(1.0, SourceItemInterface::STATUS_OUT_OF_STOCK);
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    #[DataFixture(SourceFixture::class, as: 'source')]
    #[DataFixture(SourceItemFixture::class, [
        'sku' => '$product.sku$',
        'source_code' => '$source.source_code$',
        'quantity' => 2.0,
    ])]
    public function testConcurrentRestockIsNotMarkedOutOfStock(): void
    {
        $sourceItem = $this->getSourceItem();
        $restock = clone $sourceItem;
        $restock->setQuantity(3.0);
        Bootstrap::getObjectManager()->get(SourceItemsSaveInterface::class)->execute([$restock]);
        $sourceItem->setQuantity(0.0);
        $sourceItem->setStatus(SourceItemInterface::STATUS_OUT_OF_STOCK);

        $this->decrementQtyForMultipleSourceItem->execute([$this->getDecrementData($sourceItem, 2.0)]);
        $this->assertSourceItemState(1.0, SourceItemInterface::STATUS_IN_STOCK);
    }

    /**
     * Assert quantity of source item
     *
     * @param float $firstItemExpectedQty
     * @param float $secondItemExpectedQty
     */
    private function assertSourceItemQuantity(float $firstItemExpectedQty, float $secondItemExpectedQty): void
    {
        $firstSourceItemQty = current($this->getSourceItemBySku->execute('SKU-1'))->getQuantity();
        $secondSourceItemQty = current($this->getSourceItemBySku->execute('SKU-2'))->getQuantity();
        self::assertEquals($firstItemExpectedQty, $firstSourceItemQty);
        self::assertEquals($secondItemExpectedQty, $secondSourceItemQty);
    }

    private function getSourceItem(): SourceItemInterface
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $sku = $fixtures->get('product')->getSku();
        $sourceCode = $fixtures->get('source')->getSourceCode();
        foreach ($this->getSourceItemBySku->execute($sku) as $sourceItem) {
            if ($sourceItem->getSourceCode() === $sourceCode) {
                return $sourceItem;
            }
        }

        self::fail(sprintf('Source item "%s" was not found in source "%s".', $sku, $sourceCode));
    }

    private function assertSourceItemState(float $quantity, int $status): void
    {
        $sourceItem = $this->getSourceItem();
        self::assertSame($quantity, $sourceItem->getQuantity());
        self::assertSame($status, $sourceItem->getStatus());
    }

    private function getDecrementData(
        SourceItemInterface $sourceItem,
        float $qty,
        float $minQty = 0.0,
        bool $backorders = false
    ): array {
        return [
            'source_item' => $sourceItem,
            'qty_to_decrement' => $qty,
            'stock_status_configuration' => [
                'min_qty' => $minQty,
                'backorders' => $backorders,
                'can_back_in_stock' => true,
            ],
        ];
    }
}
