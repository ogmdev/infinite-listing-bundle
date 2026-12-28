<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Ogmdev\InfiniteListingBundle\Listing\Nulls;

/**
 * @internal
 */
final readonly class ResolvedColumn
{
    public function __construct(
        public string $expression,
        public ?string $type,
        public Nulls $nulls,
        public bool $nullable,
        public bool $inListedTable = false,
        public bool $mappedField = false,
    ) {
    }

    /**
     * @param non-empty-list<self> $columns
     */
    public static function fingerprint(array $columns): string
    {
        return hash('xxh32', serialize(array_map(static fn (self $column): array => [$column->expression, $column->type, $column->nulls->name], $columns)));
    }

    public function hydrationType(): ?string
    {
        return $this->mappedField ? $this->type : null;
    }

    public function asNotNullable(): self
    {
        return new self($this->expression, $this->type, $this->nulls, false, $this->inListedTable, $this->mappedField);
    }
}
