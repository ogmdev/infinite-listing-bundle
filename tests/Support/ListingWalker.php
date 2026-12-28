<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Support;

use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Ogmdev\InfiniteListingBundle\Keyset\Window;
use Ogmdev\InfiniteListingBundle\Listing\Batch;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingDefinition;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;

final readonly class ListingWalker
{
    public function __construct(
        private ListingRegistry $listings,
        private KeysetPaginator $paginator,
        private CursorCodec $cursors,
    ) {
    }

    /**
     * @param non-empty-array<string, SortKey>|null $sortKeys
     */
    public function definition(string $listing, ?int $batchSize = null, ?array $sortKeys = null): ListingDefinition
    {
        $definition = $this->listings->definition($listing);

        return new ListingDefinition(
            $definition->name,
            $definition->source,
            $sortKeys ?? $definition->sortKeys,
            $definition->defaultSort,
            $definition->defaultDirection,
            $batchSize ?? $definition->batchSize,
            $definition->untilMaxRows,
            $definition->countTotal,
            $definition->virtualize,
            $definition->overscan,
            $definition->estimatedRowHeight,
            $definition->singleRowRecords,
            $definition->parameters,
        );
    }

    /**
     * @return Batch<object>
     */
    public function batch(ListingDefinition $definition, string $sort, Direction $direction, ?string $after = null, ?string $until = null, bool $withTotal = false, ?object $criteria = null): Batch
    {
        return $this->paginator->fetch(
            $definition,
            $this->listings->source($definition->name)->queryBuilder($criteria),
            new Window(
                $sort,
                $direction,
                null === $after ? null : $this->cursors->decode($after, $definition->name, $sort, $direction),
                null === $until ? null : $this->cursors->decode($until, $definition->name, $sort, $direction),
                $withTotal,
            ),
        );
    }

    /**
     * @return array{ids: list<string>, batches: int}
     */
    public function walk(ListingDefinition $definition, string $sort, Direction $direction): array
    {
        $ids = [];
        $batches = 0;
        $cursor = null;
        do {
            $batch = $this->batch($definition, $sort, $direction, $cursor);
            $ids = [...$ids, ...$batch->rowIds];
            $cursor = $batch->nextCursor;
            ++$batches;
            if ($batches > 10_000) {
                throw new \LogicException('The walk does not end.');
            }
        } while (null !== $cursor);

        return ['ids' => $ids, 'batches' => $batches];
    }
}
