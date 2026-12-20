<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryGraphQl\Test\Integration\Configuration;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\ModuleList\Loader;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class ModuleOrderTest extends TestCase
{
    public function testInventoryGraphQlFollowsConfigurableGraphQlWithoutBundleGraphQl(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $paths = $objectManager->get(ComponentRegistrarInterface::class)->getPaths(ComponentRegistrar::MODULE);
        if (!isset($paths['Magento_ConfigurableProductGraphQl'])) {
            $this->markTestSkipped('Magento_ConfigurableProductGraphQl is not installed.');
        }
        unset($paths['Magento_BundleGraphQl']);
        $registry = $this->createStub(ComponentRegistrarInterface::class);
        $registry->method('getPaths')->willReturnMap([[ComponentRegistrar::MODULE, $paths]]);
        $loader = $objectManager->create(Loader::class, ['moduleRegistry' => $registry]);
        $modules = $loader->load();
        $this->assertArrayNotHasKey('Magento_BundleGraphQl', $modules);
        $positions = array_flip(array_keys($modules));
        $this->assertArrayHasKey('Magento_ConfigurableProductGraphQl', $positions);
        $this->assertArrayHasKey('Magento_InventoryGraphQl', $positions);
        $this->assertGreaterThan(
            $positions['Magento_ConfigurableProductGraphQl'],
            $positions['Magento_InventoryGraphQl']
        );
    }
}
