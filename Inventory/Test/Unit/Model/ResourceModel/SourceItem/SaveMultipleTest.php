<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Test\Unit\Model\ResourceModel\SourceItem;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Inventory\Model\ResourceModel\SourceItem\SaveMultiple;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use PHPUnit\Framework\TestCase;

class SaveMultipleTest extends TestCase
{
    public function testExecuteUpdatesSourceCodeOnDuplicateForMisCasedExistingRow(): void
    {
        $resource = $this->createStub(ResourceConnection::class);
        $connection = $this->createMock(AdapterInterface::class);
        $select = $this->createStub(Select::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn('inventory_source_item');
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn([
            ['source_item_id' => 42, 'source_code' => 'Warehouse_Bravo', 'sku' => 'sku-1'],
        ]);
        $connection->method('quoteIdentifier')->willReturnCallback(
            static fn (string $identifier): string => '`' . $identifier . '`'
        );
        $connection->expects(self::never())->method('update');
        $connection->expects(self::once())->method('query')->with(
            self::callback(static fn (string $sql): bool => str_contains(
                $sql,
                'ON DUPLICATE KEY UPDATE `source_code` = VALUES(`source_code`), '
                . '`quantity` = VALUES(`quantity`), `status` = VALUES(`status`)'
            )),
            ['warehouse_bravo', 'sku-1', 5.0, SourceItemInterface::STATUS_IN_STOCK]
        );
        $sourceItem = $this->createStub(SourceItemInterface::class);
        $sourceItem->method('getSourceCode')->willReturn('warehouse_bravo');
        $sourceItem->method('getSku')->willReturn('sku-1');
        $sourceItem->method('getQuantity')->willReturn(5.0);
        $sourceItem->method('getStatus')->willReturn(SourceItemInterface::STATUS_IN_STOCK);

        (new SaveMultiple($resource))->execute([$sourceItem]);
    }
}
