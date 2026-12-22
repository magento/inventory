<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Zend_Db_Expr;

/**
 * Resolve source codes using the inventory_source.source_code column collation.
 */
class GetCanonicalSourceCodes
{
    /**
     * Initialize the source code lookup.
     *
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * Map requested source codes to stored spellings, keeping unmatched codes unchanged.
     *
     * @param array<string|null> $sourceCodes
     * @return string[]
     */
    public function execute(array $sourceCodes): array
    {
        $sourceCodes = array_values(array_unique(array_map(
            'strval',
            array_filter($sourceCodes, static fn (?string $sourceCode): bool => $sourceCode !== null)
        )));
        if (!$sourceCodes) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName(Source::TABLE_NAME_SOURCE);
        $selects = [];
        foreach ($sourceCodes as $sourceCode) {
            $selects[] = $connection->select()->from($tableName, [
                'requested_code' => new Zend_Db_Expr($connection->quote($sourceCode)),
                'source_code',
            ])->where('source_code = ?', $sourceCode);
        }
        $found = $connection->fetchPairs($connection->select()->union($selects, Select::SQL_UNION_ALL));

        return array_replace(array_combine($sourceCodes, $sourceCodes), $found);
    }
}
