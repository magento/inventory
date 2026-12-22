<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Inventory\Model\ResourceModel\GetCanonicalSourceCodes;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Zend_Db_Expr;

class GetCanonicalSourceCodesTest extends TestCase
{
    /**
     * @var ResourceConnection|Stub
     */
    private $resourceConnection;

    /**
     * @var GetCanonicalSourceCodes
     */
    private $getCanonicalSourceCodes;

    protected function setUp(): void
    {
        $this->resourceConnection = $this->createStub(ResourceConnection::class);
        $this->getCanonicalSourceCodes = new GetCanonicalSourceCodes($this->resourceConnection);
    }

    public function testExecuteMapsRequestedCodesUsingDatabaseMatches(): void
    {
        [$connection, $union] = $this->prepareSelects(['Cafe', 'cafe', 'WAREHOUSE_BRAVO', 'unknown_source']);
        $found = ['Cafe' => 'café', 'cafe' => 'café', 'WAREHOUSE_BRAVO' => 'warehouse_bravo'];
        $connection->expects(self::once())->method('fetchPairs')->with($union)->willReturn($found);

        self::assertSame(
            $found + ['unknown_source' => 'unknown_source'],
            $this->getCanonicalSourceCodes->execute(['Cafe', null, 'cafe', 'WAREHOUSE_BRAVO', 'unknown_source', 'Cafe'])
        );
    }

    public function testExecuteKeepsNumericLookingCodesAsStrings(): void
    {
        [$connection, $union] = $this->prepareSelects(['001', '42']);
        $connection->expects(self::once())->method('fetchPairs')->with($union)->willReturn([]);

        self::assertSame(['001' => '001', '42' => '42'], $this->getCanonicalSourceCodes->execute(['001', '42']));
    }

    public function testExecuteRefreshesSourceSpellingBetweenCalls(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $select = $this->createStub(Select::class);
        $this->resourceConnection->method('getConnection')->willReturn($connection);
        $this->resourceConnection->method('getTableName')->willReturn('inventory_source');
        $connection->method('quote')->willReturn("'Warehouse_Bravo'");
        $connection->method('select')->willReturn($select);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('union')->willReturnSelf();
        $connection->expects(self::exactly(2))
            ->method('fetchPairs')
            ->with($select)
            ->willReturnOnConsecutiveCalls(
                ['Warehouse_Bravo' => 'warehouse_bravo'],
                ['Warehouse_Bravo' => 'WAREHOUSE_BRAVO']
            );

        self::assertSame(
            ['Warehouse_Bravo' => 'warehouse_bravo'],
            $this->getCanonicalSourceCodes->execute(['Warehouse_Bravo'])
        );
        self::assertSame(
            ['Warehouse_Bravo' => 'WAREHOUSE_BRAVO'],
            $this->getCanonicalSourceCodes->execute(['Warehouse_Bravo'])
        );
    }

    public function testExecuteReturnsEmptyArrayForEmptyInput(): void
    {
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->expects(self::never())->method('getConnection');
        $this->getCanonicalSourceCodes = new GetCanonicalSourceCodes($resourceConnection);

        self::assertSame([], $this->getCanonicalSourceCodes->execute([]));
        self::assertSame([], $this->getCanonicalSourceCodes->execute([null, null]));
    }

    /**
     * Configure one source lookup per code and a single UNION ALL query.
     *
     * @param string[] $codes
     * @return array{AdapterInterface&MockObject, Select&MockObject}
     */
    private function prepareSelects(array $codes): array
    {
        $connection = $this->createMock(AdapterInterface::class);
        $this->resourceConnection->method('getConnection')->willReturn($connection);
        $this->resourceConnection->method('getTableName')->willReturn('prefix_inventory_source');
        $connection->expects(self::exactly(count($codes)))->method('quote')->willReturnCallback(
            static fn (string $code): string => "'" . $code . "'"
        );
        $selects = [];
        foreach ($codes as $code) {
            $select = $this->createMock(Select::class);
            $select->expects(self::once())->method('from')->with('prefix_inventory_source', [
                'requested_code' => new Zend_Db_Expr("'" . $code . "'"),
                'source_code',
            ])->willReturnSelf();
            $select->expects(self::once())->method('where')->with('source_code = ?', $code)->willReturnSelf();
            $selects[] = $select;
        }
        $union = $this->createMock(Select::class);
        $union->expects(self::once())->method('union')->with($selects, Select::SQL_UNION_ALL)->willReturnSelf();
        $connection->expects(self::exactly(count($codes) + 1))->method('select')
            ->willReturnOnConsecutiveCalls(...[...$selects, $union]);

        return [$connection, $union];
    }
}
