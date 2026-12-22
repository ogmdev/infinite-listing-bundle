<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle;

use Ogmdev\InfiniteListingBundle\Attribute\AsInfiniteListing;
use Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler\ListingPass;
use Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler\RowFunctionPass;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class OgmdevInfiniteListingBundle extends AbstractBundle
{
    public const string SOURCE_TAG = 'ogmdev_infinite_listing.source';
    public const string DEFAULTS_PARAMETER = '.ogmdev_infinite_listing.defaults';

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
        /** @var array{batch_size: mixed, until_max_rows: mixed, count_total: mixed, cursor_secret: mixed, virtualization: array{enabled: mixed, overscan: mixed, estimated_row_height: mixed}} $config */
        $configurator->import('../config/services.php');

        $container->getDefinition('ogmdev_infinite_listing.cursor_codec')->setArgument(0, $config['cursor_secret']);
        $container->setParameter(self::DEFAULTS_PARAMETER, [
            'batchSize' => $config['batch_size'],
            'untilMaxRows' => $config['until_max_rows'],
            'countTotal' => $config['count_total'],
            'virtualize' => $config['virtualization']['enabled'],
            'overscan' => $config['virtualization']['overscan'],
            'estimatedRowHeight' => $config['virtualization']['estimated_row_height'],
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

        return \is_array($bundles) && isset($bundles['SyliusGridBundle']);
    }
}
