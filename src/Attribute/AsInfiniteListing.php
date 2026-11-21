<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Attribute;

use Ogmdev\InfiniteListingBundle\Listing\Direction;

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsInfiniteListing
{
    public function __construct(
        public string $name,
        public string $defaultSort,
        public Direction $defaultDirection = Direction::Asc,
        public ?int $batchSize = null,
        public ?bool $countTotal = null,
        public ?bool $virtualize = null,
        public ?int $overscan = null,
        public ?int $estimatedRowHeight = null,
        public bool $singleRowRecords = true,
        public string $sortParameter = 'sort',
        public string $directionParameter = 'direction',
        public string $cursorParameter = 'cursor',
        public string $untilParameter = 'until',
    ) {
    }
}
