<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler;

use Ogmdev\InfiniteListingBundle\Attribute\AsInfiniteListing;
use Ogmdev\InfiniteListingBundle\Attribute\Column;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\InfiniteListingBundle;
use Ogmdev\InfiniteListingBundle\Listing\ListingDefinition;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @phpstan-import-type DefinitionShape from ListingDefinition
 */
final class ListingPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ListingRegistry::class)) {
            return;
        }

        /** @var array{batchSize: int, untilMaxRows: int, countTotal: bool, virtualize: bool, overscan: int, estimatedRowHeight: int} $defaults */
        $defaults = $container->getParameter('infinite_listing.defaults');
        $definitions = [];
        $namesByClass = [];
        $sources = [];

        foreach (array_keys($container->findTaggedServiceIds(InfiniteListingBundle::SOURCE_TAG)) as $serviceId) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($serviceId)->getClass() ?? $serviceId);
            $reflection = \is_string($class) ? $container->getReflectionClass($class, false) : null;
            if (!$reflection instanceof \ReflectionClass) {
                throw new InvalidArgumentException(\sprintf('The class of the infinite listing service "%s" cannot be found.', $serviceId));
            }
            if (!$reflection->implementsInterface(ListingSource::class)) {
                throw new InvalidArgumentException(\sprintf('The infinite listing "%s" must implement %s.', $reflection->getName(), ListingSource::class));
            }

            $definition = $this->definition($reflection, $defaults);
            if (isset($definitions[$definition['name']])) {
                throw new InvalidArgumentException(\sprintf('Two infinite listings are named "%s": %s and %s.', $definition['name'], $definitions[$definition['name']]['source'], $reflection->getName()));
            }

            ListingDefinition::fromArray($definition);
            $definitions[$definition['name']] = $definition;
            $namesByClass[$reflection->getName()] = $definition['name'];
            $sources[$definition['name']] = new Reference($serviceId);
        }

        $container->getDefinition(ListingRegistry::class)
            ->setArgument(0, $definitions)
            ->setArgument(1, $namesByClass)
            ->setArgument(2, ServiceLocatorTagPass::register($container, $sources));
    }

    /**
     * @param \ReflectionClass<object>                                                                                             $reflection
     * @param array{batchSize: int, untilMaxRows: int, countTotal: bool, virtualize: bool, overscan: int, estimatedRowHeight: int} $defaults
     *
     * @return DefinitionShape
     */
    private function definition(\ReflectionClass $reflection, array $defaults): array
    {
        $listing = ($reflection->getAttributes(AsInfiniteListing::class)[0] ?? null)?->newInstance();
        if (!$listing instanceof AsInfiniteListing) {
            throw new InvalidArgumentException(\sprintf('The infinite listing "%s" needs the #[AsInfiniteListing] attribute.', $reflection->getName()));
        }

        $sortKeys = [];
        foreach ($reflection->getAttributes(SortKey::class) as $attribute) {
            $sortKey = $attribute->newInstance();
            if (isset($sortKeys[$sortKey->name])) {
                throw new InvalidArgumentException(\sprintf('The infinite listing "%s" declares the sort key "%s" twice.', $reflection->getName(), $sortKey->name));
            }
            $sortKeys[$sortKey->name] = [
                'defaultDirection' => $sortKey->defaultDirection?->value,
                'columns' => array_map(static fn (Column $column): array => [
                    'expression' => $column->expression,
                    'type' => $column->type,
                    'nulls' => $column->nulls->value,
                    'nullable' => $column->nullable,
                ], $sortKey->columns),
            ];
        }

        if ([] === $sortKeys) {
            throw new InvalidArgumentException(\sprintf('The infinite listing "%s" needs at least one #[SortKey].', $reflection->getName()));
        }

        $parameters = [
            'sort' => $listing->sortParameter,
            'direction' => $listing->directionParameter,
            'cursor' => $listing->cursorParameter,
            'until' => $listing->untilParameter,
        ];
        if (\count(array_unique($parameters)) !== \count($parameters)) {
            throw new InvalidArgumentException(\sprintf('The query parameters of the infinite listing "%s" must have distinct names.', $reflection->getName()));
        }

        return [
            'name' => $listing->name,
            'source' => $reflection->getName(),
            'defaultSort' => $listing->defaultSort,
            'defaultDirection' => $listing->defaultDirection->value,
            'batchSize' => $listing->batchSize ?? $defaults['batchSize'],
            'untilMaxRows' => $defaults['untilMaxRows'],
            'countTotal' => $listing->countTotal ?? $defaults['countTotal'],
            'virtualize' => $listing->virtualize ?? $defaults['virtualize'],
            'overscan' => $listing->overscan ?? $defaults['overscan'],
            'estimatedRowHeight' => $listing->estimatedRowHeight ?? $defaults['estimatedRowHeight'],
            'singleRowRecords' => $listing->singleRowRecords,
            'parameters' => $parameters,
            'sortKeys' => $sortKeys,
        ];
    }
}
