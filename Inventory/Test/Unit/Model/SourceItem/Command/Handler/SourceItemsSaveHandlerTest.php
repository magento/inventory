<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Test\Unit\Model\SourceItem\Command\Handler;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Phrase;
use Magento\Framework\Validation\ValidationException;
use Magento\Framework\Validation\ValidationResult;
use Magento\Inventory\Model\IsProductAssignedToStock\CacheStorage;
use Magento\Inventory\Model\ResourceModel\GetCanonicalSourceCodes;
use Magento\Inventory\Model\ResourceModel\SourceItem\SaveMultiple;
use Magento\Inventory\Model\SourceItem\Command\Handler\SourceItemsSaveHandler;
use Magento\Inventory\Model\SourceItem\Validator\SourceItemsValidator;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class SourceItemsSaveHandlerTest extends TestCase
{
    /**
     * @var SourceItemsValidator|Stub
     */
    private $sourceItemsValidator;

    /**
     * @var SaveMultiple|Stub
     */
    private $saveMultiple;

    /**
     * @var CacheStorage|Stub
     */
    private $cacheStorage;

    /**
     * @var GetCanonicalSourceCodes|Stub
     */
    private $getCanonicalSourceCodes;

    /**
     * @var SourceItemsSaveHandler
     */
    private $handler;

    protected function setUp(): void
    {
        $this->sourceItemsValidator = $this->createStub(SourceItemsValidator::class);
        $this->saveMultiple = $this->createStub(SaveMultiple::class);
        $this->cacheStorage = $this->createStub(CacheStorage::class);
        $this->getCanonicalSourceCodes = $this->createStub(GetCanonicalSourceCodes::class);

        $validationResult = $this->createStub(ValidationResult::class);
        $validationResult->method('isValid')->willReturn(true);
        $this->sourceItemsValidator->method('validate')->willReturn($validationResult);

        $this->handler = new SourceItemsSaveHandler(
            $this->sourceItemsValidator,
            $this->saveMultiple,
            $this->createStub(LoggerInterface::class),
            $this->cacheStorage,
            $this->getCanonicalSourceCodes
        );
    }

    public function testExecuteReplacesMismatchedCaseSourceCodeWithCanonical(): void
    {
        $sourceItem = $this->createMock(SourceItemInterface::class);
        $sourceItem->method('getSourceCode')->willReturn('Warehouse_Bravo');
        $sourceItem->method('getSku')->willReturn('sku-1');
        $sourceItem->expects(self::once())
            ->method('setSourceCode')
            ->with('warehouse_bravo');

        $this->getCanonicalSourceCodes->method('execute')
            ->willReturn(['Warehouse_Bravo' => 'warehouse_bravo']);

        $this->handler->execute([$sourceItem]);
    }

    public function testExecuteLooksUpDistinctNonNullSourceCodes(): void
    {
        $items = [];
        foreach (['Warehouse_Bravo', null, 'Warehouse_Bravo', 'cafe'] as $code) {
            $item = $this->createStub(SourceItemInterface::class);
            $item->method('getSourceCode')->willReturn($code);
            $item->method('getSku')->willReturn('sku-1');
            $items[] = $item;
        }
        $resolver = $this->createMock(GetCanonicalSourceCodes::class);
        $resolver->expects(self::once())->method('execute')->with(['Warehouse_Bravo', 'cafe'])->willReturn([]);
        $handler = new SourceItemsSaveHandler(
            $this->sourceItemsValidator,
            $this->saveMultiple,
            $this->createStub(LoggerInterface::class),
            $this->cacheStorage,
            $resolver
        );

        $handler->execute($items);
    }

    public function testExecuteUsesDatabaseAccentMatchWithoutCaseFolding(): void
    {
        $sourceItem = $this->createMock(SourceItemInterface::class);
        $sourceItem->method('getSourceCode')->willReturn('Cafe');
        $sourceItem->method('getSku')->willReturn('sku-1');
        $sourceItem->expects(self::once())->method('setSourceCode')->with('café');
        $this->getCanonicalSourceCodes->method('execute')->willReturn(['Cafe' => 'café']);

        $this->handler->execute([$sourceItem]);
    }

    public function testExecutePreservesNullSourceCodeForValidation(): void
    {
        $sourceItem = $this->createMock(SourceItemInterface::class);
        $sourceItem->method('getSourceCode')->willReturn(null);
        $sourceItem->method('getSku')->willReturn('sku-1');
        $sourceItem->expects(self::never())->method('setSourceCode');
        $this->getCanonicalSourceCodes->method('execute')->willReturn(['' => '']);

        $this->handler->execute([$sourceItem]);
    }

    public function testExecuteLeavesUnmatchedSourceCodeUntouched(): void
    {
        $sourceItem = $this->createMock(SourceItemInterface::class);
        $sourceItem->method('getSourceCode')->willReturn('unknown_source');
        $sourceItem->method('getSku')->willReturn('sku-1');
        $sourceItem->expects(self::never())->method('setSourceCode');

        $this->getCanonicalSourceCodes->method('execute')
            ->willReturn(['unknown_source' => 'unknown_source']);

        $this->handler->execute([$sourceItem]);
    }

    public function testExecuteTranslatesCanonicalLookupFailure(): void
    {
        $failure = new RuntimeException('Source lookup failed');
        $getCanonicalSourceCodes = $this->createMock(GetCanonicalSourceCodes::class);
        $getCanonicalSourceCodes->expects(self::once())
            ->method('execute')
            ->willThrowException($failure);
        $saveMultiple = $this->createMock(SaveMultiple::class);
        $saveMultiple->expects(self::never())->method('execute');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with($failure->getMessage());
        $handler = new SourceItemsSaveHandler(
            $this->sourceItemsValidator,
            $saveMultiple,
            $logger,
            $this->cacheStorage,
            $getCanonicalSourceCodes
        );

        try {
            $handler->execute([$this->createStub(SourceItemInterface::class)]);
            self::fail('Expected the lookup failure to be translated');
        } catch (CouldNotSaveException $exception) {
            self::assertSame($failure, $exception->getPrevious());
        }
    }

    public function testExecutePreservesValidationException(): void
    {
        $failure = new ValidationException(new Phrase('Invalid source item'));
        $validator = $this->createStub(SourceItemsValidator::class);
        $validator->method('validate')->willThrowException($failure);
        $saveMultiple = $this->createMock(SaveMultiple::class);
        $saveMultiple->expects(self::never())->method('execute');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $this->getCanonicalSourceCodes->method('execute')->willReturn([]);
        $handler = new SourceItemsSaveHandler(
            $validator,
            $saveMultiple,
            $logger,
            $this->cacheStorage,
            $this->getCanonicalSourceCodes
        );

        $this->expectExceptionObject($failure);
        $handler->execute([$this->createStub(SourceItemInterface::class)]);
    }

    public function testExecutePreservesUnexpectedValidatorFailure(): void
    {
        $failure = new RuntimeException('Validator failed');
        $validator = $this->createStub(SourceItemsValidator::class);
        $validator->method('validate')->willThrowException($failure);
        $saveMultiple = $this->createMock(SaveMultiple::class);
        $saveMultiple->expects(self::never())->method('execute');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $this->getCanonicalSourceCodes->method('execute')->willReturn([]);
        $handler = new SourceItemsSaveHandler(
            $validator,
            $saveMultiple,
            $logger,
            $this->cacheStorage,
            $this->getCanonicalSourceCodes
        );

        $this->expectExceptionObject($failure);
        $handler->execute([$this->createStub(SourceItemInterface::class)]);
    }
}
