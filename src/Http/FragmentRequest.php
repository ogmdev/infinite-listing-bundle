<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Http;

use Ogmdev\InfiniteListingBundle\Listing\ListingDefinition;
use Symfony\Component\HttpFoundation\Request;

/**
 * @internal
 */
final readonly class FragmentRequest
{
    public const string FRAME_HEADER = 'Turbo-Frame';

    public static function targetsAPager(Request $request): bool
    {
        return str_ends_with((string) $request->headers->get(self::FRAME_HEADER), ListingDefinition::PAGER_SUFFIX);
    }

    public static function targetsPagerOf(Request $request, ListingDefinition $definition): bool
    {
        return $request->headers->get(self::FRAME_HEADER) === $definition->pagerId();
    }
}
