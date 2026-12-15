<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Test\Unit\Model\SourceItem\Command;

use Magento\Framework\Exception\InputException;
use Magento\Framework\Validation\ValidationResult;
use Magento\Inventory\Model\ResourceModel\SourceItem\DecrementQtyForMultipleSourceItem;
use Magento\Inventory\Model\SourceItem\Command\DecrementSourceItemQty;
use Magento\Inventory\Model\SourceItem\Validator\SourceItemsValidator;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class DecrementSourceItemQtyTest extends TestCase
{
    #[DataProvider('invalidConfigurationDataProvider')]
    public function testRejectsInvalidStockStatusConfiguration(mixed $configuration): void
    {
        $validator = $this->createStub(SourceItemsValidator::class);
        $validator->method('validate')->willReturn(new ValidationResult([]));
        $resource = $this->createMock(DecrementQtyForMultipleSourceItem::class);
        $resource->expects($this->never())->method('execute');
        $command = new DecrementSourceItemQty(
            $validator,
            $resource,
            $this->createStub(LoggerInterface::class)
        );
        $this->expectException(InputException::class);
        $command->execute([
            [
                'source_item' => $this->createStub(SourceItemInterface::class),
                'qty_to_decrement' => 1.0,
                'stock_status_configuration' => $configuration,
            ],
        ]);
    }

    /**
     * @return array
     */
    public static function invalidConfigurationDataProvider(): array
    {
        return [
            'null configuration' => [null],
            'missing threshold' => [['backorders' => false, 'can_back_in_stock' => true]],
            'invalid threshold' => [['min_qty' => 'invalid', 'backorders' => false, 'can_back_in_stock' => true]],
            'infinite threshold' => [['min_qty' => INF, 'backorders' => false, 'can_back_in_stock' => true]],
            'invalid backorders' => [['min_qty' => 0.0, 'backorders' => 1, 'can_back_in_stock' => true]],
            'invalid reactivation flag' => [['min_qty' => 0.0, 'backorders' => false, 'can_back_in_stock' => 1]],
        ];
    }

    #[DataProvider('invalidQuantityDataProvider')]
    public function testRejectsInvalidDeltaWithStockStatusConfiguration(mixed $qty): void
    {
        $validator = $this->createStub(SourceItemsValidator::class);
        $validator->method('validate')->willReturn(new ValidationResult([]));
        $resource = $this->createMock(DecrementQtyForMultipleSourceItem::class);
        $resource->expects($this->never())->method('execute');
        $command = new DecrementSourceItemQty(
            $validator,
            $resource,
            $this->createStub(LoggerInterface::class)
        );
        $this->expectException(InputException::class);
        $command->execute([
            [
                'source_item' => $this->createStub(SourceItemInterface::class),
                'qty_to_decrement' => $qty,
                'stock_status_configuration' => [
                    'min_qty' => 0.0,
                    'backorders' => false,
                    'can_back_in_stock' => true,
                ],
            ],
        ]);
    }

    /**
     * @return array
     */
    public static function invalidQuantityDataProvider(): array
    {
        return [
            'infinite delta' => [INF],
            'not a number' => [NAN],
            'non-numeric delta' => ['invalid'],
            'missing delta' => [null],
        ];
    }
}
