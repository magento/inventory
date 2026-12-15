<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\ResourceModel;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Zend_Db_Expr;

/**
 * Build status changes from the persisted row and its post-decrement quantity.
 */
class StockStatusExpressionBuilder
{
    /**
     * The expression must be assigned before quantity; both quantity columns use DECIMAL(12,4).
     *
     * @param AdapterInterface $connection
     * @param string $quantityExpression
     * @param string $statusField
     * @param float $minQty
     * @param bool $backorders
     * @param bool $canBackInStock
     * @return Zend_Db_Expr
     */
    public function execute(
        AdapterInterface $connection,
        string $quantityExpression,
        string $statusField,
        float $minQty,
        bool $backorders,
        bool $canBackInStock
    ): Zend_Db_Expr {
        $quantity = 'CAST((' . $quantityExpression . ') AS DECIMAL(12,4))';
        $threshold = $connection->quote($minQty);
        $status = $connection->quoteIdentifier($statusField);
        $atThreshold = $backorders ? '0' : $quantity . ' = ' . $threshold;
        $canReactivate = $canBackInStock ? $quantity . ' > ' . $threshold : '0';
        $remainOutOfStock = $status . ' = ' . SourceItemInterface::STATUS_OUT_OF_STOCK
            . ' AND NOT (' . $canReactivate . ')';

        return new Zend_Db_Expr($connection->getCheckSql(
            '(' . $atThreshold . ') OR (' . $remainOutOfStock . ')',
            SourceItemInterface::STATUS_OUT_OF_STOCK,
            SourceItemInterface::STATUS_IN_STOCK
        ));
    }
}
