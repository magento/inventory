<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Integration\Model\ResourceModel;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\InventoryApi\Api\GetSourceItemsBySkuInterface;
use Magento\Inventory\Model\ResourceModel\SourceItem\DecrementQtyForMultipleSourceItem;
use Magento\InventoryCatalog\Model\ResourceModel\DecrementQtyForLegacyStock;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DecrementQtyForLegacyStockTest extends TestCase
{
    #[DataFixture(ProductFixture::class, [
        'extension_attributes' => [
            'stock_item' => [
                'qty' => 2.0,
                'is_in_stock' => true,
                'use_config_manage_stock' => false,
                'manage_stock' => true,
                'use_config_min_qty' => false,
                'min_qty' => 0.0,
                'use_config_backorders' => false,
                'backorders' => 0,
            ],
        ],
    ], 'product')]
    public function testStaleSnapshotsDoNotLeaveDepletedLegacyStockInStock(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $product = DataFixtureStorageManager::getStorage()->get('product');
        $sourceItems = $objectManager->get(GetSourceItemsBySkuInterface::class)->execute($product->getSku());
        self::assertCount(1, $sourceItems);
        $initialSourceItem = current($sourceItems);
        $resource = $objectManager->get(DecrementQtyForLegacyStock::class);
        foreach ([clone $initialSourceItem, clone $initialSourceItem] as $sourceItem) {
            $sourceItem->setQuantity(1.0);
            $resource->execute([
                [
                    'source_item' => $sourceItem,
                    'qty_to_decrement' => 1.0,
                    'stock_status_configuration' => [
                        'min_qty' => 0.0,
                        'backorders' => false,
                        'can_back_in_stock' => true,
                    ],
                ],
            ]);
        }

        $this->assertLegacyStockState((int)$product->getId(), 0.0, 0);
    }

    #[DataFixture(ProductFixture::class, [
        'extension_attributes' => [
            'stock_item' => [
                'qty' => 2.0,
                'is_in_stock' => false,
                'use_config_manage_stock' => false,
                'manage_stock' => true,
                'use_config_min_qty' => false,
                'min_qty' => 0.0,
                'use_config_backorders' => false,
                'backorders' => 0,
            ],
        ],
    ], 'product')]
    #[DataProvider('reactivationDataProvider')]
    public function testPositiveDeductionKeepsSourceAndLegacyReactivationPoliciesDistinct(
        bool $canBackInStock,
        int $legacyStatus
    ): void {
        $objectManager = Bootstrap::getObjectManager();
        $product = DataFixtureStorageManager::getStorage()->get('product');
        $sourceItems = $objectManager->get(GetSourceItemsBySkuInterface::class)->execute($product->getSku());
        $sourceItem = current($sourceItems);
        self::assertSame(0, $sourceItem->getStatus());
        $decrementItems = [
            [
                'source_item' => $sourceItem,
                'qty_to_decrement' => 1.0,
                'stock_status_configuration' => [
                    'min_qty' => 0.0,
                    'backorders' => false,
                    'can_back_in_stock' => $canBackInStock,
                ],
            ],
        ];
        $objectManager->get(DecrementQtyForMultipleSourceItem::class)->execute($decrementItems);
        $objectManager->get(DecrementQtyForLegacyStock::class)->execute($decrementItems);

        $this->assertLegacyStockState((int)$product->getId(), 1.0, $legacyStatus);
        $sourceItems = $objectManager->get(GetSourceItemsBySkuInterface::class)->execute($product->getSku());
        $sourceItem = current($sourceItems);
        self::assertSame(1.0, $sourceItem->getQuantity());
        self::assertSame(0, $sourceItem->getStatus());
    }

    public static function reactivationDataProvider(): array
    {
        return [
            'legacy reactivation enabled' => [true, 1],
            'legacy reactivation disabled' => [false, 0],
        ];
    }

    private function assertLegacyStockState(int $productId, float $quantity, int $status): void
    {
        $connection = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $row = $connection->getConnection()->fetchRow($connection->getConnection()->select()
            ->from($connection->getTableName('cataloginventory_stock_item'), ['qty', 'is_in_stock'])
            ->where('product_id = ?', $productId)->where('website_id = ?', 0));
        self::assertSame($quantity, (float)$row['qty']);
        self::assertSame($status, (int)$row['is_in_stock']);
    }
}
