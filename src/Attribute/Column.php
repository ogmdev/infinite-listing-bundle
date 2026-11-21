<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Attribute;

use Ogmdev\InfiniteListingBundle\Listing\Nulls;

final readonly class Column
{
    public function __construct(
        public string $expression,
        public ?string $type = null,
        public Nulls $nulls = Nulls::Last,
        public ?bool $nullable = null,
    ) {
        if ('' === trim($expression)) {
            throw new \InvalidArgumentException('A sort column needs a DQL expression.');
        }
    }
}
