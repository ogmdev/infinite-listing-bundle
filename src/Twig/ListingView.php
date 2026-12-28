<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Twig;

use Ogmdev\InfiniteListingBundle\Cursor\CursorPayload;
use Ogmdev\InfiniteListingBundle\Http\ListingRequest;
use Ogmdev\InfiniteListingBundle\Listing\Batch;

final readonly class ListingView
{
    private const int HEADER_ROWS = 1;

    /**
     * @internal
     *
     * @param Batch<mixed> $batch
     */
    public function __construct(
        private ListingRequest $request,
        private Batch $batch,
        public bool $filtered = false,
    ) {
    }

    public function prefix(): string
    {
        return $this->request->definition->name;
    }

    public function rowsId(): string
    {
        return $this->request->definition->rowsId();
    }

    public function pagerId(): string
    {
        return $this->request->definition->pagerId();
    }

    /**
     * @return list<mixed>
     */
    public function rows(): array
    {
        return $this->batch->rows;
    }

    public function isEmpty(): bool
    {
        return $this->batch->isEmpty() && !$this->request->after instanceof CursorPayload;
    }

    public function fragment(): bool
    {
        return $this->request->fragment;
    }

    public function reloading(): bool
    {
        return $this->request->until instanceof CursorPayload;
    }

    public function hasMore(): bool
    {
        return $this->batch->hasMore();
    }

    public function nextUrl(): ?string
    {
        return null === $this->batch->nextCursor ? null : $this->request->cursorUrl($this->batch->nextCursor);
    }

    public function lastCursor(): ?string
    {
        return $this->batch->lastCursor;
    }

    public function reloadUrl(): string
    {
        return $this->request->firstBatchUrl();
    }

    public function untilParameter(): string
    {
        return $this->request->definition->parameters['until'];
    }

    public function total(): ?int
    {
        return $this->batch->total;
    }

    public function loaded(): int
    {
        return $this->batch->loaded();
    }

    public function sort(): string
    {
        return $this->request->sort;
    }

    public function direction(): string
    {
        return $this->request->direction->value;
    }

    public function virtualize(): bool
    {
        return $this->request->definition->virtualize;
    }

    public function overscan(): int
    {
        return $this->request->definition->overscan;
    }

    public function estimatedRowHeight(): int
    {
        return $this->request->definition->estimatedRowHeight;
    }

    public function singleRowRecords(): bool
    {
        return $this->request->definition->singleRowRecords;
    }

    public function ariaRowCount(): ?int
    {
        return $this->singleRowRecords() ? (null === $this->total() ? -1 : $this->total() + self::HEADER_ROWS) : null;
    }

    public function isSortable(string $sort): bool
    {
        return isset($this->request->definition->sortKeys[$sort]);
    }

    public function isSortedBy(string $sort): bool
    {
        return $sort === $this->request->sort;
    }

    public function ariaSort(string $sort): ?string
    {
        return $this->isSortedBy($sort) ? $this->request->direction->ariaSort() : null;
    }

    public function sortUrl(string $sort): string
    {
        if (!$this->isSortable($sort)) {
            throw new \InvalidArgumentException(\sprintf('The listing "%s" has no sort key "%s".', $this->prefix(), $sort));
        }

        return $this->request->sortUrl($sort);
    }

    public function rowId(int $index): string
    {
        return $this->request->definition->rowIdPrefix().($this->batch->rowIds[$index] ?? throw new \OutOfRangeException(\sprintf('The batch has no row %d.', $index)));
    }

    public function ariaRowIndex(int $index): ?int
    {
        return $this->singleRowRecords() ? $this->batch->offset + $index + 1 + self::HEADER_ROWS : null;
    }
}
