<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\SourceItem\Command;

use Exception;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Validation\ValidationException;
use Magento\Inventory\Model\ResourceModel\SourceItem\DecrementQtyForMultipleSourceItem;
use Magento\Inventory\Model\SourceItem\Validator\SourceItemsValidator;
use Psr\Log\LoggerInterface;

/**
 * Decrement quantity for source item
 */
class DecrementSourceItemQty
{
    /**
     * @var SourceItemsValidator
     */
    private $sourceItemsValidator;

    /**
     * @var DecrementQtyForMultipleSourceItem
     */
    private $decrementSourceItem;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param SourceItemsValidator $sourceItemsValidator
     * @param DecrementQtyForMultipleSourceItem $decrementSourceItem
     * @param LoggerInterface $logger
     */
    public function __construct(
        SourceItemsValidator $sourceItemsValidator,
        DecrementQtyForMultipleSourceItem $decrementSourceItem,
        LoggerInterface $logger
    ) {
        $this->sourceItemsValidator = $sourceItemsValidator;
        $this->decrementSourceItem = $decrementSourceItem;
        $this->logger = $logger;
    }

    /**
     * Decrement quantity for Multiple Source
     *
     * @param array $sourceItemDecrementData
     * @return void
     * @throws InputException
     * @throws ValidationException
     * @throws CouldNotSaveException
     */
    public function execute(array $sourceItemDecrementData): void
    {
        $this->validateSourceItems($sourceItemDecrementData);
        try {
            $this->decrementSourceItem->execute($sourceItemDecrementData);
        } catch (Exception $e) {
            $this->logger->error($e->getMessage());
            throw new CouldNotSaveException(__('Could not save Source Item'), $e);
        }
    }

    /**
     * Validate source items data
     *
     * @param array $sourceItemDecrementData
     * @return void
     * @throws InputException
     * @throws ValidationException
     */
    private function validateSourceItems(array $sourceItemDecrementData): void
    {
        $sourceItems = array_column($sourceItemDecrementData, 'source_item');
        if (empty($sourceItems)) {
            throw new InputException(__('Input data is empty'));
        }
        $validationResult = $this->sourceItemsValidator->validate($sourceItems);
        if (!$validationResult->isValid()) {
            $error = current($validationResult->getErrors());
            throw new ValidationException(__('Validation Failed: ' . $error), null, 0, $validationResult);
        }
        $this->validateStockStatusConfiguration($sourceItemDecrementData);
    }

    /**
     * Validate optional status policy before persisting any source item.
     *
     * @param array $sourceItemDecrementData
     * @return void
     * @throws InputException
     */
    private function validateStockStatusConfiguration(array $sourceItemDecrementData): void
    {
        foreach ($sourceItemDecrementData as $decrementItem) {
            if (!array_key_exists('stock_status_configuration', $decrementItem)) {
                continue;
            }
            if (!$this->isValidStockStatusConfiguration($decrementItem['stock_status_configuration'])) {
                throw new InputException(__('Invalid stock status configuration.'));
            }
            $qty = $decrementItem['qty_to_decrement'] ?? null;
            if ((!is_int($qty) && !is_float($qty)) || !is_finite((float)$qty)) {
                throw new InputException(__('Quantity to decrement must be a finite number.'));
            }
        }
    }

    /**
     * Check the policy without coercing invalid scalar input.
     *
     * @param mixed $configuration
     * @return bool
     */
    private function isValidStockStatusConfiguration(mixed $configuration): bool
    {
        return is_array($configuration)
            && isset($configuration['min_qty'], $configuration['backorders'], $configuration['can_back_in_stock'])
            && (is_int($configuration['min_qty']) || is_float($configuration['min_qty']))
            && is_finite((float)$configuration['min_qty'])
            && is_bool($configuration['backorders'])
            && is_bool($configuration['can_back_in_stock']);
    }
}
