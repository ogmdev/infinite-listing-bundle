<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Unit\DependencyInjection;

use Doctrine\ORM\Configuration;
use Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler\RowFunctionPass;
use Ogmdev\InfiniteListingBundle\Keyset\RowFunction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class RowFunctionPassTest extends TestCase
{
    public function testEveryEntityManagerKnowsTheRowFunction(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('doctrine.entity_managers', ['default' => 'doctrine.orm.default_entity_manager', 'archive' => 'doctrine.orm.archive_entity_manager']);
        $container->register('doctrine.orm.default_configuration', Configuration::class);
        $container->register('doctrine.orm.archive_configuration', Configuration::class);

        new RowFunctionPass()->process($container);

        foreach (['default', 'archive'] as $name) {
            self::assertSame(
                [['addCustomStringFunction', [RowFunction::NAME, RowFunction::class]]],
                $container->getDefinition(\sprintf('doctrine.orm.%s_configuration', $name))->getMethodCalls(),
            );
        }
    }
}
