<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventorySales\Test\Unit\Plugin\StockState;

use Magento\CatalogInventory\Api\StockStateInterface;
use Magento\Framework\DataObject;
use Magento\Framework\DataObject\Factory as ObjectFactory;
use Magento\InventoryCatalogApi\Model\GetProductTypesBySkusInterface;
use Magento\InventoryCatalogApi\Model\GetSkusByProductIdsInterface;
use Magento\InventorySales\Model\GetBackorder;
use Magento\InventorySales\Plugin\StockState\CheckQuoteItemQtyPlugin;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CheckQuoteItemQtyPluginTest extends TestCase
{
    /**
     * @var GetBackorder|MockObject
     */
    private $getBackorder;

    /**
     * @var ObjectFactory|MockObject
     */
    private $objectFactory;

    /**
     * @var GetSkusByProductIdsInterface|MockObject
     */
    private $getSkusByProductIds;

    /**
     * @var GetProductTypesBySkusInterface|MockObject
     */
    private $getProductTypesBySkus;

    /**
     * @var CheckQuoteItemQtyPlugin
     */
    private $plugin;

    protected function setUp(): void
    {
        $this->getBackorder = $this->createMock(GetBackorder::class);
        $this->objectFactory = $this->createMock(ObjectFactory::class);
        $this->getSkusByProductIds = $this->createMock(GetSkusByProductIdsInterface::class);
        $this->getProductTypesBySkus = $this->createMock(GetProductTypesBySkusInterface::class);
        $this->plugin = new CheckQuoteItemQtyPlugin(
            $this->getBackorder,
            $this->objectFactory,
            $this->getSkusByProductIds,
            $this->getProductTypesBySkus
        );
    }

    public function testBundleProductTypeReturnsNoError(): void
    {
        $this->getSkusByProductIds->method('execute')->with([10])->willReturn([10 => 'bundle-2']);
        $this->getProductTypesBySkus->method('execute')
            ->with(['bundle-2'])
            ->willReturn(['bundle-2' => 'bundle']);
        $this->objectFactory->expects($this->once())->method('create')->willReturn(new DataObject());
        $this->getBackorder->expects($this->never())->method('execute');
        $result = $this->plugin->aroundCheckQuoteItemQty(
            $this->createStub(StockStateInterface::class),
            fn () => null,
            10,
            1,
            1,
            1,
            1
        );

        $this->assertFalse($result->getHasError());
    }

    #[DataProvider('nonBundleProductTypes')]
    public function testNonBundleProductDelegatesToGetBackorder(string $productType): void
    {
        $expected = new DataObject(['has_error' => false]);
        $this->getSkusByProductIds->method('execute')->with([5])->willReturn([5 => 'simple-1']);
        $this->getProductTypesBySkus->method('execute')
            ->with(['simple-1'])
            ->willReturn(['simple-1' => $productType]);
        $this->objectFactory->expects($this->never())->method('create');
        $this->getBackorder->expects($this->once())
            ->method('execute')
            ->with(5, 2, 2, 1)
            ->willReturn($expected);

        $result = $this->plugin->aroundCheckQuoteItemQty(
            $this->createStub(StockStateInterface::class),
            fn () => null,
            5,
            2,
            2,
            2,
            1
        );

        $this->assertSame($expected, $result);
    }

    public static function nonBundleProductTypes(): array
    {
        return [
            'simple' => ['simple'],
            'virtual' => ['virtual'],
            'downloadable' => ['downloadable'],
            'grouped' => ['grouped'],
            'configurable' => ['configurable'],
            'custom' => ['custom'],
        ];
    }
}
