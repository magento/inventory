<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\ResourceModel\SourceItem;

use Magento\Framework\App\ResourceConnection;
use Magento\Inventory\Model\ResourceModel\SourceItem as SourceItemResourceModel;
use Magento\Inventory\Model\ResourceModel\StockStatusExpressionBuilder;

/**
 * Implementation of SourceItem decrement qty operation for specific db layer
 */
class DecrementQtyForMultipleSourceItem
{
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var StockStatusExpressionBuilder
     */
    private StockStatusExpressionBuilder $stockStatusExpressionBuilder;

    /**
     * @param ResourceConnection $resourceConnection
     * @param StockStatusExpressionBuilder|null $stockStatusExpressionBuilder
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        ?StockStatusExpressionBuilder $stockStatusExpressionBuilder = null
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->stockStatusExpressionBuilder = $stockStatusExpressionBuilder ?? new StockStatusExpressionBuilder();
    }

    /**
     * Decrement qty for source item
     *
     * @param array $decrementItems
     * @return void
     */
    public function execute(array $decrementItems): void
    {
        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName(SourceItemResourceModel::TABLE_NAME_SOURCE_ITEM);
        if (!count($decrementItems)) {
            return;
        }
        foreach ($decrementItems as $decrementItem) {
            $sourceItem = $decrementItem['source_item'];
            $where = [
                'source_code = ?' => $sourceItem->getSourceCode(),
                'sku = ?' => $sourceItem->getSku()
            ];
            $quantityExpression = new \Zend_Db_Expr('quantity - ' . $decrementItem['qty_to_decrement']);
            $data = ['quantity' => $quantityExpression];
            if (array_key_exists('stock_status_configuration', $decrementItem)) {
                $configuration = $decrementItem['stock_status_configuration'];
                $data = [
                    'status' => $this->stockStatusExpressionBuilder->execute(
                        $connection,
                        (string)$quantityExpression,
                        'status',
                        $configuration['min_qty'],
                        $configuration['backorders'],
                        $decrementItem['qty_to_decrement'] < 0 && $configuration['can_back_in_stock']
                    ),
                    'quantity' => $quantityExpression,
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
