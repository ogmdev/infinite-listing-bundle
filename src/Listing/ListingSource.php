<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Listing;

use Doctrine\ORM\QueryBuilder;

interface ListingSource
{
    public function queryBuilder(?object $criteria): QueryBuilder;
}
