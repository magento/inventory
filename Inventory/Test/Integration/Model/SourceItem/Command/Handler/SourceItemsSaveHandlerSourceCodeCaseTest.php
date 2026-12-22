<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Test\Integration\Model\SourceItem\Command\Handler;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\App\ResourceConnection;
use Magento\Inventory\Model\ResourceModel\Source;
use Magento\Inventory\Model\ResourceModel\SourceItem as SourceItemResource;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\Data\SourceItemInterfaceFactory;
use Magento\InventoryApi\Api\GetSourceItemsBySkuInterface;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a source item saved with a source code differing only by case is persisted
 * under the canonical source code stored in inventory_source.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @magentoAppArea adminhtml
 */
class SourceItemsSaveHandlerSourceCodeCaseTest extends TestCase
{
    /**
     * @var DataFixtureStorage
     */
    private $fixtures;

    /**
     * @var SourceItemsSaveInterface
     */
    private $sourceItemsSave;

    /**
     * @var GetSourceItemsBySkuInterface
     */
    private $getSourceItemsBySku;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->fixtures = Bootstrap::getObjectManager()->get(DataFixtureStorageManager::class)->getStorage();
        $this->sourceItemsSave = Bootstrap::getObjectManager()->create(SourceItemsSaveInterface::class);
        $this->getSourceItemsBySku = Bootstrap::getObjectManager()->create(GetSourceItemsBySkuInterface::class);
    }

    #[
        DataFixture(SourceFixture::class, ['source_code' => 'warehouse_bravo'], 'source'),
        DataFixture(ProductFixture::class, [], 'product'),
    ]
    public function testSourceItemIsStoredUnderCanonicalSourceCodeCase(): void
    {
        $sku = $this->fixtures->get('product')->getSku();

        $dataObjectHelper = Bootstrap::getObjectManager()->create(DataObjectHelper::class);
        $data = [
            SourceItemInterface::SOURCE_CODE => 'Warehouse_Bravo',
            SourceItemInterface::SKU => $sku,
            SourceItemInterface::QUANTITY => 25,
            SourceItemInterface::STATUS => SourceItemInterface::STATUS_IN_STOCK,
        ];

        $sourceItemFactory = Bootstrap::getObjectManager()->get(SourceItemInterfaceFactory::class);
        $sourceItem = $sourceItemFactory->create();
        $dataObjectHelper->populateWithArray($sourceItem, $data, SourceItemInterface::class);

        $this->sourceItemsSave->execute([$sourceItem]);

        $storedSourceItems = $this->getSourceItemsBySku->execute($sku);
        $storedSourceCodes = array_map(
            static fn (SourceItemInterface $sourceItem): string => $sourceItem->getSourceCode(),
            $storedSourceItems
        );

        self::assertContains('warehouse_bravo', $storedSourceCodes);
        self::assertNotContains('Warehouse_Bravo', $storedSourceCodes);
    }

    #[DataFixture(SourceFixture::class, ['source_code' => 'warehouse_bravo'], 'source')]
    #[DataFixture(ProductFixture::class, [], 'product')]
    public function testExistingMisCasedRowRetainsIdAndUpdatesQuantityAndStatus(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $tableName = $resource->getTableName(SourceItemResource::TABLE_NAME_SOURCE_ITEM);
        $sku = $this->fixtures->get('product')->getSku();
        $connection->insert($tableName, [
            SourceItemInterface::SOURCE_CODE => 'Warehouse_Bravo',
            SourceItemInterface::SKU => $sku,
            SourceItemInterface::QUANTITY => 1,
            SourceItemInterface::STATUS => SourceItemInterface::STATUS_OUT_OF_STOCK,
        ]);
        $sourceItemId = $connection->lastInsertId($tableName);
        $sourceItem = $objectManager->get(SourceItemInterfaceFactory::class)->create();
        $sourceItem->setSourceCode('Warehouse_Bravo');
        $sourceItem->setSku($sku);
        $sourceItem->setQuantity(5);
        $sourceItem->setStatus(SourceItemInterface::STATUS_IN_STOCK);

        $this->sourceItemsSave->execute([$sourceItem]);

        $rows = $connection->fetchAll(
            $connection->select()->from($tableName)->where('sku = ?', $sku)
                ->where('source_code = ?', 'warehouse_bravo')
        );
        self::assertCount(1, $rows);
        self::assertSame((string) $sourceItemId, (string) $rows[0]['source_item_id']);
        self::assertSame('warehouse_bravo', $rows[0][SourceItemInterface::SOURCE_CODE]);
        self::assertSame(5.0, (float) $rows[0][SourceItemInterface::QUANTITY]);
        self::assertSame(SourceItemInterface::STATUS_IN_STOCK, (int) $rows[0][SourceItemInterface::STATUS]);
        self::assertSame('warehouse_bravo', $sourceItem->getSourceCode());
    }

    #[DataFixture(SourceFixture::class, ['source_code' => 'café'], 'source')]
    #[DataFixture(ProductFixture::class, [], 'product')]
    #[DbIsolation(true)]
    public function testAccentVariantUsesStoredSourceCodeAndRetainsItemId(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $sourceTable = $resource->getTableName(Source::TABLE_NAME_SOURCE);
        $collation = $connection->fetchOne(
            $connection->select()->from('information_schema.COLUMNS', ['COLLATION_NAME'])
                ->where('TABLE_SCHEMA = DATABASE()')
                ->where('TABLE_NAME = ?', $sourceTable)
                ->where('COLUMN_NAME = ?', 'source_code')
        );
        self::assertNotEmpty($collation, 'The inventory_source.source_code collation must be available.');
        $matchedCode = $connection->fetchOne(
            $connection->select()->from($sourceTable, ['source_code'])->where('source_code = ?', 'cafe')
        );
        if ($matchedCode !== 'café') {
            self::markTestSkipped(
                'This regression requires an accent-insensitive source_code collation; configured: ' . $collation
            );
        }

        $tableName = $resource->getTableName(SourceItemResource::TABLE_NAME_SOURCE_ITEM);
        $sku = $this->fixtures->get('product')->getSku();
        $connection->insert($tableName, [
            SourceItemInterface::SOURCE_CODE => 'café',
            SourceItemInterface::SKU => $sku,
            SourceItemInterface::QUANTITY => 1,
            SourceItemInterface::STATUS => SourceItemInterface::STATUS_OUT_OF_STOCK,
        ]);
        $sourceItemId = $connection->lastInsertId($tableName);
        $sourceItem = $objectManager->get(SourceItemInterfaceFactory::class)->create();
        $sourceItem->setSourceCode('cafe');
        $sourceItem->setSku($sku);
        $sourceItem->setQuantity(5);
        $sourceItem->setStatus(SourceItemInterface::STATUS_IN_STOCK);

        $this->sourceItemsSave->execute([$sourceItem]);

        $rows = $connection->fetchAll(
            $connection->select()->from($tableName)->where('sku = ?', $sku)->where('source_code = ?', 'café')
        );
        self::assertCount(1, $rows);
        self::assertSame((string) $sourceItemId, (string) $rows[0]['source_item_id']);
        self::assertSame('café', $rows[0][SourceItemInterface::SOURCE_CODE]);
        self::assertSame('café', $sourceItem->getSourceCode());
    }
}
