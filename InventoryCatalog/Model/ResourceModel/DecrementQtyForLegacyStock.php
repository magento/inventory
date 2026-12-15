<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Model\ResourceModel;

use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Inventory\Model\ResourceModel\StockStatusExpressionBuilder;
use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;
use Magento\InventoryCatalogApi\Model\GetProductIdsBySkusInterface;

/**
 * Synchronization between legacy stock items and given source items after decrement quantity
 */
class DecrementQtyForLegacyStock
{
    /**
     * @var DefaultSourceProviderInterface
     */
    private $defaultSourceProvider;

    /**
     * @var GetProductIdsBySkusInterface
     */
    private $getProductIdsBySkus;

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var StockStatusExpressionBuilder
     */
    private StockStatusExpressionBuilder $stockStatusExpressionBuilder;

    /**
     * @param DefaultSourceProviderInterface $defaultSourceProvider
     * @param GetProductIdsBySkusInterface $getProductIdsBySkus
     * @param ResourceConnection $resourceConnection
     * @param StockStatusExpressionBuilder|null $stockStatusExpressionBuilder
     */
    public function __construct(
        DefaultSourceProviderInterface $defaultSourceProvider,
        GetProductIdsBySkusInterface $getProductIdsBySkus,
        ResourceConnection $resourceConnection,
        ?StockStatusExpressionBuilder $stockStatusExpressionBuilder = null
    ) {
        $this->defaultSourceProvider = $defaultSourceProvider;
        $this->getProductIdsBySkus = $getProductIdsBySkus;
        $this->resourceConnection = $resourceConnection;
        $this->stockStatusExpressionBuilder = $stockStatusExpressionBuilder ?? new StockStatusExpressionBuilder();
    }

    /**
     * Decrement quantity for legacy stock after decrements quantity of msi stock
     *
     * @param array $decrementItems
     * @return void
     */
    public function execute(array $decrementItems): void
    {
        if (!count($decrementItems)) {
            return;
        }
        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName('cataloginventory_stock_item');
        foreach ($decrementItems as $decrementItem) {
            $sourceItem = $decrementItem['source_item'];
            if ($sourceItem->getSourceCode() !== $this->defaultSourceProvider->getCode()) {
                continue;
            }

            $sku = $sourceItem->getSku();
            try {
                $productId = (int)$this->getProductIdsBySkus->execute([$sku])[$sku];
            } catch (NoSuchEntityException $e) {
                // Skip synchronization for not existed product
                continue;
            }

            $where = [
                StockItemInterface::PRODUCT_ID . ' = ?' => $productId,
                'website_id = ?' => 0
            ];
            $quantityExpression = new \Zend_Db_Expr('qty - ' . $decrementItem['qty_to_decrement']);
            if (array_key_exists('stock_status_configuration', $decrementItem)) {
                $configuration = $decrementItem['stock_status_configuration'];
                $data = [
                    'is_in_stock' => $this->stockStatusExpressionBuilder->execute(
                        $connection,
                        (string)$quantityExpression,
                        'is_in_stock',
                        $configuration['min_qty'],
                        $configuration['backorders'],
                        $configuration['can_back_in_stock']
                    ),
                    'qty' => $quantityExpression,
                ];
            } else {
                $data = [
                    'qty' => $quantityExpression,
                    'is_in_stock' => (int)$sourceItem->getStatus(),
                ];
            }
            $connection->update(
                [$tableName],
                $data,
                $where
            );
        }
    }
}
