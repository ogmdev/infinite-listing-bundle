<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Listing;

use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Attribute\AsInfiniteListing;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;

#[AsInfiniteListing('virtual-books', defaultSort: 'title', virtualize: true, overscan: 4, estimatedRowHeight: 41)]
#[SortKey('title', 'b.title')]
#[SortKey('author', ['b.author', 'b.title'])]
final readonly class VirtualBookListing implements ListingSource
{
    public function __construct(private BookQuery $books)
    {
    }

    public function queryBuilder(?object $criteria): QueryBuilder
    {
        return $this->books->filtered($criteria);
    }
}
