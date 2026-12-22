<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Ogmdev\InfiniteListingBundle\Cursor\CursorPayload;
use Ogmdev\InfiniteListingBundle\Listing\Direction;

/**
 * @internal
 */
final readonly class Window
{
    public function __construct(
        public string $sort,
        public Direction $direction,
        public ?CursorPayload $after = null,
        public ?CursorPayload $until = null,
        public bool $withTotal = false,
    ) {
    }
}
