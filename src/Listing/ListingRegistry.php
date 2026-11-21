<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Listing;

use Psr\Container\ContainerInterface;

/**
 * @phpstan-import-type DefinitionShape from ListingDefinition
 */
final class ListingRegistry
{
    /** @var array<string, ListingDefinition> */
    private array $built = [];

    /**
     * @param array<string, DefinitionShape> $definitions
     * @param array<string, string>          $namesByClass
     */
    public function __construct(
        private readonly array $definitions,
        private readonly array $namesByClass,
        private readonly ContainerInterface $sources,
    ) {
    }

    public function has(string $nameOrClass): bool
    {
        return isset($this->definitions[$this->nameOf($nameOrClass)]);
    }

    public function definition(string $nameOrClass): ListingDefinition
    {
        $name = $this->nameOf($nameOrClass);
        $definition = $this->definitions[$name] ?? throw new \InvalidArgumentException(\sprintf('No infinite listing is named or implemented by "%s". Known listings: %s.', $nameOrClass, [] === $this->definitions ? 'none' : implode(', ', array_keys($this->definitions))));

        return $this->built[$name] ??= ListingDefinition::fromArray($definition);
    }

    public function source(string $nameOrClass): ListingSource
    {
        $source = $this->sources->get($this->definition($nameOrClass)->name);
        if (!$source instanceof ListingSource) {
            throw new \LogicException(\sprintf('The source of the listing "%s" must implement %s.', $nameOrClass, ListingSource::class));
        }

        return $source;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->definitions);
    }

    private function nameOf(string $nameOrClass): string
    {
        return $this->namesByClass[$nameOrClass] ?? $nameOrClass;
    }
}
