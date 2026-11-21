<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Listing;

interface RowsDecorator
{
    /**
     * @param list<object> $entities
     *
     * @return list<mixed>
     */
    public function decorate(array $entities, ?object $criteria): array;
}
