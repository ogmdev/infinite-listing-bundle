<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler;

use Ogmdev\InfiniteListingBundle\Attribute\AsInfiniteListing;
use Ogmdev\InfiniteListingBundle\Attribute\Column;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\Listing\ListingDefinition;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;
use Ogmdev\InfiniteListingBundle\OgmdevInfiniteListingBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @internal
 */
final class ListingPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('ogmdev_infinite_listing.registry')) {
            return;
        }

        /** @var array{batchSize: mixed, untilMaxRows: mixed, countTotal: mixed, virtualize: mixed, overscan: mixed, estimatedRowHeight: mixed} $defaults */
        $defaults = $container->getParameter(OgmdevInfiniteListingBundle::DEFAULTS_PARAMETER);
        $definitions = [];
        $namesByClass = [];
        $sources = [];

        foreach (array_keys($container->findTaggedServiceIds(OgmdevInfiniteListingBundle::SOURCE_TAG)) as $serviceId) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($serviceId)->getClass() ?? $serviceId);
            $reflection = \is_string($class) ? $container->getReflectionClass($class, false) : null;
            if (!$reflection instanceof \ReflectionClass) {
                throw new InvalidArgumentException(\sprintf('The class of the infinite listing service "%s" cannot be found.', $serviceId));
            }
            if (!$reflection->implementsInterface(ListingSource::class)) {
                throw new InvalidArgumentException(\sprintf('The infinite listing "%s" must implement %s.', $reflection->getName(), ListingSource::class));
            }
            $listing = ($reflection->getAttributes(AsInfiniteListing::class)[0] ?? null)?->newInstance();
            if (!$listing instanceof AsInfiniteListing) {
                throw new InvalidArgumentException(\sprintf('The infinite listing "%s" needs the #[AsInfiniteListing] attribute.', $reflection->getName()));
            }
            if (isset($definitions[$listing->name])) {
                throw new InvalidArgumentException(\sprintf('Two infinite listings are named "%s": %s and %s.', $listing->name, array_search($listing->name, $namesByClass, true), $reflection->getName()));
            }

            $definitions[$listing->name] = $this->definition($container, $reflection, $listing, $defaults);
            $namesByClass[$reflection->getName()] = $listing->name;
            $sources[$listing->name] = new Reference($serviceId);
        }

        $container->getDefinition('ogmdev_infinite_listing.registry')
            ->setArgument(0, $definitions)
            ->setArgument(1, $namesByClass)
            ->setArgument(2, ServiceLocatorTagPass::register($container, $sources));
    }

    /**
     * @param \ReflectionClass<object>                                                                                                       $reflection
     * @param array{batchSize: mixed, untilMaxRows: mixed, countTotal: mixed, virtualize: mixed, overscan: mixed, estimatedRowHeight: mixed} $defaults
     */
    private function definition(ContainerBuilder $container, \ReflectionClass $reflection, AsInfiniteListing $listing, array $defaults): Definition
    {
        $literal = $container->getParameterBag()->escapeValue(...);

        $sortKeys = [];
        foreach ($reflection->getAttributes(SortKey::class) as $attribute) {
            $sortKey = $attribute->newInstance();
            if (isset($sortKeys[$sortKey->name])) {
                throw new InvalidArgumentException(\sprintf('The infinite listing "%s" declares the sort key "%s" twice.', $reflection->getName(), $sortKey->name));
            }
            $sortKeys[$sortKey->name] = new Definition(SortKey::class, [
                $literal($sortKey->name),
                array_map(
                    static fn (Column $column): Definition => new Definition(Column::class, [$literal($column->expression), $literal($column->type), $column->nulls, $column->nullable]),
                    $sortKey->columns,
                ),
                $sortKey->defaultDirection,
            ]);
        }

        if ([] === $sortKeys) {
            throw new InvalidArgumentException(\sprintf('The infinite listing "%s" needs at least one #[SortKey].', $reflection->getName()));
        }

        ListingDefinition::assertNameAndDefaultSort($listing->name, array_keys($sortKeys), $listing->defaultSort);

        $parameters = [
            'sort' => $listing->sortParameter,
            'direction' => $listing->directionParameter,
            'cursor' => $listing->cursorParameter,
            'until' => $listing->untilParameter,
        ];
        if (\count(array_unique($parameters)) !== \count($parameters)) {
            throw new InvalidArgumentException(\sprintf('The query parameters of the infinite listing "%s" must have distinct names.', $reflection->getName()));
        }

        if (!$listing->singleRowRecords && true === $listing->virtualize) {
            throw new InvalidArgumentException(\sprintf('The infinite listing "%s" cannot virtualize records of several rows: a virtualized record is one element.', $reflection->getName()));
        }

        return new Definition(ListingDefinition::class, [
            $listing->name,
            $reflection->getName(),
            $literal($sortKeys),
            $literal($listing->defaultSort),
            $listing->defaultDirection,
            $listing->batchSize ?? $defaults['batchSize'],
            $defaults['untilMaxRows'],
            $listing->countTotal ?? $defaults['countTotal'],
            $listing->singleRowRecords ? $listing->virtualize ?? $defaults['virtualize'] : false,
            $listing->overscan ?? $defaults['overscan'],
            $listing->estimatedRowHeight ?? $defaults['estimatedRowHeight'],
            $listing->singleRowRecords,
            $literal($parameters),
        ]);
    }
}
