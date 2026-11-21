<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Listing;

final readonly class BookFilter
{
    public function __construct(public ?string $query = null)
    {
    }

    public function isActive(): bool
    {
        return null !== $this->query && '' !== trim($this->query);
    }
}
