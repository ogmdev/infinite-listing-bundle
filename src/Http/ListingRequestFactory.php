<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Http;

use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Cursor\CursorPayload;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingDefinition;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;
use Symfony\Component\HttpFoundation\Request;

/**
 * @internal
 */
final readonly class ListingRequestFactory
{
    public function __construct(private CursorCodec $cursors)
    {
    }

    /**
     * @param array<string, mixed> $query
     */
    public function create(?Request $request, ListingDefinition $definition, ListingSource $source, string $sort, Direction $direction, array $query): ListingRequest
    {
        $fragment = $request instanceof Request && FragmentRequest::targetsPagerOf($request, $definition);
        $cursor = fn (string $parameter): ?CursorPayload => $fragment
            ? $this->decode($query[$definition->parameters[$parameter]] ?? null, $definition, $sort, $direction)
            : null;

        return new ListingRequest(
            $definition,
            $source,
            $sort,
            $direction,
            $cursor('cursor'),
            $cursor('until'),
            $fragment,
            $request instanceof Request ? $request->getBaseUrl().$request->getPathInfo() : '',
            $query,
        );
    }

    private function decode(mixed $cursor, ListingDefinition $definition, string $sort, Direction $direction): ?CursorPayload
    {
        return \is_string($cursor) && '' !== $cursor ? $this->cursors->decode($cursor, $definition->name, $sort, $direction) : null;
    }
}
