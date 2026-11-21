<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Listing;

enum Direction: string
{
    case Asc = 'asc';
    case Desc = 'desc';

    public function reversed(): self
    {
        return self::Asc === $this ? self::Desc : self::Asc;
    }

    public function ariaSort(): string
    {
        return self::Asc === $this ? 'ascending' : 'descending';
    }
}
