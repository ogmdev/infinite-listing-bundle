<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler;

use Ogmdev\InfiniteListingBundle\Keyset\RowFunction;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * @internal
 */
final class RowFunctionPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('doctrine.entity_managers')) {
            return;
        }

        /** @var array<string, string> $entityManagers */
        $entityManagers = $container->getParameter('doctrine.entity_managers');
        foreach (array_keys($entityManagers) as $name) {
            $container->getDefinition(\sprintf('doctrine.orm.%s_configuration', $name))
                ->addMethodCall('addCustomStringFunction', [RowFunction::NAME, RowFunction::class]);
        }
    }
}
