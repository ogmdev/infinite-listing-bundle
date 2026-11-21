<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Listing;

final readonly class Batch
{
    /**
     * @param list<mixed>  $rows
     * @param list<string> $rowIds
     */
    public function __construct(
        public array $rows,
        public array $rowIds,
        public int $offset,
        public ?string $nextCursor,
        public ?string $lastCursor,
        public ?int $total,
    ) {
        if (\count($rows) !== \count($rowIds)) {
            throw new \LogicException('A batch carries one id per row.');
        }
    }

    public function isEmpty(): bool
    {
        return [] === $this->rows;
    }

    public function hasMore(): bool
    {
        return null !== $this->nextCursor;
    }

    public function loaded(): int
    {
        return $this->offset + \count($this->rows);
    }
}
