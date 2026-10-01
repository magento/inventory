<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventorySales\Plugin\StockState;

use Magento\Framework\App\ObjectManager;
use Magento\CatalogInventory\Api\StockStateInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventorySales\Model\GetBackorder;
use Magento\InventoryCatalogApi\Model\GetProductTypesBySkusInterface;
use Magento\InventoryCatalogApi\Model\GetSkusByProductIdsInterface;
use Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface;
use Magento\Framework\DataObject\Factory as ObjectFactory;

/**
 * Replace legacy quote item check
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CheckQuoteItemQtyPlugin
{
    /**
     * @var GetBackorder
     */
    private $getBackorder;

    /**
     * @var ObjectFactory
     */
    private $objectFactory;

    /**
     * @var GetSkusByProductIdsInterface
     */
    private $getSkusByProductIds;

    /**
     * @var GetProductTypesBySkusInterface
     */
    private $getProductTypesBySkus;

    /**
     * @var IsSourceItemManagementAllowedForProductTypeInterface
     */
    private $isSourceItemManagementAllowedForProductType;

    /**
     * @param GetBackorder|null $getBackorder
     * @param ObjectFactory|null $objectFactory
     * @param GetSkusByProductIdsInterface|null $getSkusByProductIds
     * @param GetProductTypesBySkusInterface|null $getProductTypesBySkus
     * @param IsSourceItemManagementAllowedForProductTypeInterface|null $isSourceItemManagementAllowedForProductType
     */
    public function __construct(
        ?GetBackorder $getBackorder = null,
        ?ObjectFactory $objectFactory = null,
        ?GetSkusByProductIdsInterface $getSkusByProductIds = null,
        ?GetProductTypesBySkusInterface $getProductTypesBySkus = null,
        ?IsSourceItemManagementAllowedForProductTypeInterface $isSourceItemManagementAllowedForProductType = null
    ) {
        $this->getBackorder = $getBackorder
            ?? ObjectManager::getInstance()->get(GetBackorder::class);
        $this->objectFactory = $objectFactory
            ?? ObjectManager::getInstance()->get(ObjectFactory::class);
        $this->getSkusByProductIds = $getSkusByProductIds
            ?? ObjectManager::getInstance()->get(GetSkusByProductIdsInterface::class);
        $this->getProductTypesBySkus = $getProductTypesBySkus
            ?? ObjectManager::getInstance()->get(GetProductTypesBySkusInterface::class);
        $this->isSourceItemManagementAllowedForProductType = $isSourceItemManagementAllowedForProductType
            ?? ObjectManager::getInstance()->get(IsSourceItemManagementAllowedForProductTypeInterface::class);
    }

    /**
     * Replace legacy quote item check
     *
     * @param StockStateInterface $subject
     * @param \Closure $proceed
     * @param int $productId
     * @param float $itemQty
     * @param float $qtyToCheck
     * @param float $origQty
     * @param int|null $scopeId
     *
     * @return DataObject
     * @throws LocalizedException
     * @throws NoSuchEntityException
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundCheckQuoteItemQty(
        StockStateInterface $subject,
        \Closure $proceed,
        $productId,
        $itemQty,
        $qtyToCheck,
        $origQty,
        $scopeId = null
    ) {
        $productSku = $this->getSkusByProductIds->execute([$productId])[$productId];
        $productType = $this->getProductTypesBySkus->execute([$productSku])[$productSku];
        if (!$this->isSourceItemManagementAllowedForProductType->execute($productType)) {
            $result = $this->objectFactory->create();
            $result->setHasError(false);
            return $result;
        }
        return $this->getBackorder->execute((int) $productId, $itemQty, $qtyToCheck, $scopeId);
    }
}
