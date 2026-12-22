<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Listing;

use Psr\Container\ContainerInterface;

/**
 * @internal
 */
final readonly class ListingRegistry
{
    /**
     * @param array<string, ListingDefinition> $definitions
     * @param array<string, string>            $namesByClass
     */
    public function __construct(
        private array $definitions,
        private array $namesByClass,
        private ContainerInterface $sources,
    ) {
    }

    public function definition(string $nameOrClass): ListingDefinition
    {
        return $this->definitions[$this->namesByClass[$nameOrClass] ?? $nameOrClass]
            ?? throw new \InvalidArgumentException(\sprintf('No infinite listing is named or implemented by "%s". Known listings: %s.', $nameOrClass, [] === $this->definitions ? 'none' : implode(', ', array_keys($this->definitions))));
    }

    public function source(string $nameOrClass): ListingSource
    {
        $source = $this->sources->get($this->definition($nameOrClass)->name);
        if (!$source instanceof ListingSource) {
            throw new \LogicException(\sprintf('The source of the listing "%s" must implement %s.', $nameOrClass, ListingSource::class));
        }

        return $source;
    }
}
