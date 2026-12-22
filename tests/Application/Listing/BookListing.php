<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Listing;

use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Attribute\AsInfiniteListing;
use Ogmdev\InfiniteListingBundle\Attribute\Column;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;

#[AsInfiniteListing('books', defaultSort: 'title', countTotal: true)]
#[SortKey('title', 'b.title')]
#[SortKey('author', ['b.author', 'b.title'])]
#[SortKey('published', 'b.publishedAt', defaultDirection: Direction::Desc)]
#[SortKey('rating', new Column('b.rating', nulls: Nulls::First))]
#[SortKey('author-rating', ['b.author', new Column('b.rating', nulls: Nulls::First)])]
final readonly class BookListing implements ListingSource
{
    public function __construct(private BookQuery $books)
    {
    }

    public function queryBuilder(?object $criteria): QueryBuilder
    {
        return $this->books->filtered($criteria);
    }
}
