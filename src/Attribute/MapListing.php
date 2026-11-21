<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Attribute;

use Ogmdev\InfiniteListingBundle\Http\ListingRequestValueResolver;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;

#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapListing extends ValueResolver
{
    /**
     * @param class-string<ListingSource>|string $listing
     */
    public function __construct(public readonly string $listing)
    {
        parent::__construct(ListingRequestValueResolver::class);
    }
}
