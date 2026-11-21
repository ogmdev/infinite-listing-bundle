<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Listing;

use Ogmdev\InfiniteListingBundle\Attribute\Column;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;

/**
 * @phpstan-type ColumnShape array{expression: string, type: ?string, nulls: string, nullable: ?bool}
 * @phpstan-type SortKeyShape array{defaultDirection: ?string, columns: non-empty-list<ColumnShape>}
 * @phpstan-type DefinitionShape array{
 *     name: string,
 *     source: string,
 *     defaultSort: string,
 *     defaultDirection: string,
 *     batchSize: int,
 *     untilMaxRows: int,
 *     countTotal: bool,
 *     virtualize: bool,
 *     overscan: int,
 *     estimatedRowHeight: int,
 *     singleRowRecords: bool,
 *     parameters: array{sort: string, direction: string, cursor: string, until: string},
 *     sortKeys: non-empty-array<string, SortKeyShape>,
 * }
 */
final readonly class ListingDefinition
{
    public const string NAME_PATTERN = '/^[a-z][a-z0-9-]*$/';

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
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw new \InvalidArgumentException(\sprintf('The listing name "%s" must match %s: it prefixes HTML ids and event names.', $name, self::NAME_PATTERN));
        }
        if (!isset($sortKeys[$defaultSort])) {
            throw new \InvalidArgumentException(\sprintf('The default sort "%s" of the listing "%s" is not one of its sort keys (%s).', $defaultSort, $name, implode(', ', array_keys($sortKeys))));
        }
        if ($batchSize < 1) {
            throw new \InvalidArgumentException(\sprintf('The batch size of the listing "%s" must be positive.', $name));
        }
    }

    /**
     * @param DefinitionShape $definition
     */
    public static function fromArray(array $definition): self
    {
        $sortKeys = [];
        foreach ($definition['sortKeys'] as $sortName => $sortKey) {
            $sortKeys[$sortName] = new SortKey(
                $sortName,
                array_map(
                    static fn (array $column): Column => new Column($column['expression'], $column['type'], Nulls::from($column['nulls']), $column['nullable']),
                    $sortKey['columns'],
                ),
                null === $sortKey['defaultDirection'] ? null : Direction::from($sortKey['defaultDirection']),
            );
        }

        return new self(
            $definition['name'],
            $definition['source'],
            $sortKeys,
            $definition['defaultSort'],
            Direction::from($definition['defaultDirection']),
            $definition['batchSize'],
            $definition['untilMaxRows'],
            $definition['countTotal'],
            $definition['virtualize'],
            $definition['overscan'],
            $definition['estimatedRowHeight'],
            $definition['singleRowRecords'],
            $definition['parameters'],
        );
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
        return $this->name.'-next';
    }

    public function rowIdPrefix(): string
    {
        return $this->name.'-row-';
    }
}
