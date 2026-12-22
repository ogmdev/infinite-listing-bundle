<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle;

use Ogmdev\InfiniteListingBundle\Attribute\AsInfiniteListing;
use Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid\KeysetDriver;
use Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler\ListingPass;
use Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler\RowFunctionPass;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class InfiniteListingBundle extends AbstractBundle
{
    public const string SOURCE_TAG = 'infinite_listing.source';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->integerNode('batch_size')->min(1)->max(200)->defaultValue(25)->end()
                ->integerNode('until_max_rows')->min(1)->max(5000)->defaultValue(500)->end()
                ->booleanNode('count_total')->defaultFalse()->end()
                ->scalarNode('cursor_secret')->cannotBeEmpty()->defaultValue('%kernel.secret%')->end()
                ->arrayNode('virtualization')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->integerNode('overscan')->min(0)->max(100)->defaultValue(8)->end()
                        ->integerNode('estimated_row_height')->min(1)->max(2000)->defaultValue(48)->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        if (!$this->isAssetMapperAvailable($container)) {
            return;
        }

        $container->prependExtensionConfig('framework', [
            'asset_mapper' => [
                'paths' => [
                    __DIR__.'/../assets/dist' => '@ogmdev/infinite-listing-bundle',
                ],
            ],
        ]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $configurator->import('../config/services.php');

        $virtualization = \is_array($config['virtualization'] ?? null) ? $config['virtualization'] : [];
        $container->setParameter('infinite_listing.cursor_secret', $this->setting($config, 'cursor_secret', 'string'));
        $container->setParameter('infinite_listing.defaults', [
            'batchSize' => $this->setting($config, 'batch_size', 'int'),
            'untilMaxRows' => $this->setting($config, 'until_max_rows', 'int'),
            'countTotal' => $this->setting($config, 'count_total', 'bool'),
            'virtualize' => $this->setting($virtualization, 'enabled', 'bool'),
            'overscan' => $this->setting($virtualization, 'overscan', 'int'),
            'estimatedRowHeight' => $this->setting($virtualization, 'estimated_row_height', 'int'),
        ]);

        $container->registerAttributeForAutoconfiguration(
            AsInfiniteListing::class,
            static function (ChildDefinition $definition): void {
                $definition->addTag(self::SOURCE_TAG);
            },
        );

        if ($this->isSyliusGridAvailable($container)) {
            $configurator->import('../config/sylius_grid.php');
        }
    }

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ListingPass());
        $container->addCompilerPass(new RowFunctionPass());
    }

    /**
     * @param array<array-key, mixed> $config
     */
    private function setting(array $config, string $key, string $type): int|bool|string
    {
        $value = $config[$key] ?? null;
        if (\is_int($value) || \is_bool($value) || \is_string($value)) {
            if (get_debug_type($value) === $type) {
                return $value;
            }
        }

        throw new \LogicException(\sprintf('The processed "%s" setting is not a %s.', $key, $type));
    }

    private function isAssetMapperAvailable(ContainerBuilder $container): bool
    {
        if (!interface_exists(AssetMapperInterface::class)) {
            return false;
        }

        $bundles = $container->getParameter('kernel.bundles_metadata');
        if (!\is_array($bundles) || !isset($bundles['FrameworkBundle']) || !\is_array($bundles['FrameworkBundle']) || !\is_string($bundles['FrameworkBundle']['path'] ?? null)) {
            return false;
        }

        return isset($bundles['AssetMapperBundle']) || is_file($bundles['FrameworkBundle']['path'].'/Resources/config/asset_mapper.php');
    }

    private function isSyliusGridAvailable(ContainerBuilder $container): bool
    {
        $bundles = $container->getParameter('kernel.bundles');

        return \is_array($bundles) && isset($bundles['SyliusGridBundle']) && class_exists(KeysetDriver::class);
    }
}
