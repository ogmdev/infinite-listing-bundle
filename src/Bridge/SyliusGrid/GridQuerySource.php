<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid;

use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;

/**
 * @internal
 */
final readonly class GridQuerySource implements ListingSource
{
    public function __construct(private QueryBuilder $queryBuilder)
    {
    }

    public function queryBuilder(?object $criteria): QueryBuilder
    {
        return $this->queryBuilder;
    }
}
