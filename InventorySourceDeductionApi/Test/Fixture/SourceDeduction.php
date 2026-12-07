<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventorySourceDeductionApi\Test\Fixture;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterfaceFactory;
use Magento\InventorySalesApi\Api\Data\SalesEventInterfaceFactory;
use Magento\InventorySalesApi\Api\GetStockBySalesChannelInterface;
use Magento\InventorySourceDeductionApi\Model\ItemToDeductInterfaceFactory;
use Magento\InventorySourceDeductionApi\Model\SourceDeductionRequestInterfaceFactory;
use Magento\InventorySourceDeductionApi\Model\SourceDeductionServiceInterface;
use Magento\TestFramework\Fixture\Data\ProcessorInterface;
use Magento\TestFramework\Fixture\DataFixtureInterface;

class SourceDeduction implements DataFixtureInterface
{
    private const DEFAULT_DATA = [
        'source_code' => 'default',
        'items' => [],
        'sales_channel_code' => 'base',
        'event_type' => 'shipment_created',
    ];

    public function __construct(
        private readonly SourceDeductionServiceInterface $sourceDeductionService,
        private readonly SourceDeductionRequestInterfaceFactory $requestFactory,
        private readonly ItemToDeductInterfaceFactory $itemFactory,
        private readonly SalesChannelInterfaceFactory $salesChannelFactory,
        private readonly SalesEventInterfaceFactory $salesEventFactory,
        private readonly ProcessorInterface $dataProcessor,
        private readonly ResourceConnection $resourceConnection,
        private readonly GetStockBySalesChannelInterface $getStockBySalesChannel
    ) {
    }

    /**
     * Execute a real deduction and retain database snapshots for multi-step assertions.
     *
     * @param array $data
     * @return DataObject|null
     */
    public function apply(array $data = []): ?DataObject
    {
        $data = $this->dataProcessor->process($this, array_replace(self::DEFAULT_DATA, $data));
        if (!$data['items']) {
            throw new InputException(__('Deduction items are required.'));
        }
        $items = [];
        $skus = [];
        foreach ($data['items'] as $item) {
            $items[] = $this->itemFactory->create(['sku' => $item['sku'], 'qty' => $item['qty']]);
            $skus[] = $item['sku'];
        }
        $salesChannel = $this->salesChannelFactory->create([
            'data' => [
                'type' => 'website',
                'code' => $data['sales_channel_code'],
            ],
        ]);
        $request = $this->requestFactory->create([
            'sourceCode' => $data['source_code'],
            'items' => $items,
            'salesChannel' => $salesChannel,
            'salesEvent' => $this->salesEventFactory->create([
                'type' => $data['event_type'],
                'objectType' => 'order',
                'objectId' => '0',
            ]),
        ]);
        $this->sourceDeductionService->execute($request);
        $stockId = (int)$this->getStockBySalesChannel->execute($salesChannel)->getStockId();

        return new DataObject([
            'states' => $this->getStates(array_values(array_unique($skus)), $data['source_code'], $stockId),
        ]);
    }

    private function getStates(array $skus, string $sourceCode, int $stockId): array
    {
        $connection = $this->resourceConnection->getConnection();
        $states = [];
        foreach ($skus as $sku) {
            $source = $connection->fetchRow($connection->select()
                ->from($this->resourceConnection->getTableName('inventory_source_item'), ['quantity', 'status'])
                ->where('sku = ?', $sku)->where('source_code = ?', $sourceCode));
            $legacy = $connection->fetchRow($connection->select()
                ->from(
                    ['stock_item' => $this->resourceConnection->getTableName('cataloginventory_stock_item')],
                    ['qty', 'is_in_stock']
                )
                ->join(
                    ['product' => $this->resourceConnection->getTableName('catalog_product_entity')],
                    'product.entity_id = stock_item.product_id',
                    []
                )
                ->where('product.sku = ?', $sku)->where('stock_item.website_id = ?', 0));
            $stock = $connection->fetchRow($connection->select()
                ->from(
                    $this->resourceConnection->getTableName('inventory_stock_' . $stockId),
                    ['quantity', 'is_salable']
                )
                ->where('sku = ?', $sku));
            if (!$source || !$legacy || !$stock) {
                throw new NoSuchEntityException(__('Deduction state is missing for SKU %1.', $sku));
            }
            $states[$sku] = [
                'source' => ['quantity' => (float)$source['quantity'], 'status' => (int)$source['status']],
                'legacy' => ['qty' => (float)$legacy['qty'], 'is_in_stock' => (bool)$legacy['is_in_stock']],
                'index' => ['quantity' => (float)$stock['quantity'], 'is_salable' => (bool)$stock['is_salable']],
            ];
        }
        return $states;
    }
}
