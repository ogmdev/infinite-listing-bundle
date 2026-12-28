<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Cursor;

use Ogmdev\InfiniteListingBundle\Exception\InvalidCursorException;
use Ogmdev\InfiniteListingBundle\Listing\Direction;

/**
 * @internal
 */
final readonly class CursorPayload
{
    /**
     * @param list<int|float|string|bool|null> $values
     */
    public function __construct(
        public string $listing,
        public string $sort,
        public Direction $direction,
        public string $columns,
        public array $values,
        public int|string $id,
        public int $position,
    ) {
        if ($position < 0) {
            throw InvalidCursorException::malformed();
        }
    }

    public function withPosition(int $position): self
    {
        return new self($this->listing, $this->sort, $this->direction, $this->columns, $this->values, $this->id, $position);
    }
}
