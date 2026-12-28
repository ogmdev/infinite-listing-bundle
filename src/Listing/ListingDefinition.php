<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Listing;

use Ogmdev\InfiniteListingBundle\Attribute\SortKey;

final readonly class ListingDefinition
{
    public const string NAME_PATTERN = '/^[a-z][a-z0-9-]*$/';
    public const string PAGER_SUFFIX = '-next';

    /**
     * @param non-empty-array<string, SortKey>                                      $sortKeys
     * @param array{sort: string, direction: string, cursor: string, until: string} $parameters
     */
    public function __construct(
        public string $name,
        public string $source,
        public array $sortKeys,
        public string $defaultSort,
        public Direction $defaultDirection,
        public int $batchSize,
        public int $untilMaxRows,
        public bool $countTotal,
        public bool $virtualize,
        public int $overscan,
        public int $estimatedRowHeight,
        public bool $singleRowRecords,
        public array $parameters,
    ) {
        self::assertNameAndDefaultSort($name, array_keys($sortKeys), $defaultSort);
        if ($batchSize < 1) {
            throw new \InvalidArgumentException(\sprintf('The batch size of the listing "%s" must be positive.', $name));
        }
    }

    /**
     * @internal
     *
     * @param list<string> $sortNames
     */
    public static function assertNameAndDefaultSort(string $name, array $sortNames, string $defaultSort): void
    {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw new \InvalidArgumentException(\sprintf('The listing name "%s" must match %s: it prefixes HTML ids and event names.', $name, self::NAME_PATTERN));
        }
        if (!\in_array($defaultSort, $sortNames, true)) {
            throw new \InvalidArgumentException(\sprintf('The default sort "%s" of the listing "%s" is not one of its sort keys (%s).', $defaultSort, $name, implode(', ', $sortNames)));
        }
    }

    public function sortOrDefault(?string $sort): string
    {
        return null !== $sort && isset($this->sortKeys[$sort]) ? $sort : $this->defaultSort;
    }

    public function directionOrDefault(string $sort, ?string $direction): Direction
    {
        return Direction::tryFrom($direction ?? '') ?? $this->sortKeys[$sort]->defaultDirection ?? $this->defaultDirection;
    }

    public function defaultDirectionOf(string $sort): Direction
    {
        return $this->sortKeys[$sort]->defaultDirection ?? $this->defaultDirection;
    }

    public function rowsId(): string
    {
        return $this->name.'-rows';
    }

    public function pagerId(): string
    {
        return $this->name.self::PAGER_SUFFIX;
    }

    public function rowIdPrefix(): string
    {
        return $this->name.'-row-';
    }
}
