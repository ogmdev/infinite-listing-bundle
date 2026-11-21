<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Http;

use Ogmdev\InfiniteListingBundle\Attribute\MapListing;
use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Cursor\CursorPayload;
use Ogmdev\InfiniteListingBundle\Cursor\InvalidCursor;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final readonly class ListingRequestValueResolver implements ValueResolverInterface
{
    public function __construct(
        private ListingRegistry $listings,
        private CursorCodec $cursors,
    ) {
    }

    /**
     * @return iterable<ListingRequest>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $attribute = $argument->getAttributesOfType(MapListing::class, ArgumentMetadata::IS_INSTANCEOF)[0] ?? null;
        if (null === $attribute) {
            return [];
        }

        $definition = $this->listings->definition($attribute->listing);
        $parameters = $definition->parameters;
        $sort = $definition->sortOrDefault($this->stringParameter($request, $parameters['sort']));
        $direction = $definition->directionOrDefault($sort, $this->stringParameter($request, $parameters['direction']));

        return [new ListingRequest(
            $definition,
            $this->listings->source($definition->name),
            $sort,
            $direction,
            $this->cursor($request, $parameters['cursor'], $definition->name, $sort, $direction),
            $this->cursor($request, $parameters['until'], $definition->name, $sort, $direction),
            FragmentRequest::targetsFrame($request, $definition->pagerId()),
            $request->getBaseUrl().$request->getPathInfo(),
            $request->query->all(),
        )];
    }

    private function cursor(Request $request, string $parameter, string $listing, string $sort, Direction $direction): ?CursorPayload
    {
        $cursor = $this->stringParameter($request, $parameter);
        if (null === $cursor || '' === $cursor) {
            return null;
        }

        try {
            return $this->cursors->decode($cursor, $listing, $sort, $direction);
        } catch (InvalidCursor $invalid) {
            throw new UnprocessableEntityHttpException($invalid->getMessage(), $invalid);
        }
    }

    private function stringParameter(Request $request, string $name): ?string
    {
        $value = $request->query->all()[$name] ?? null;

        return \is_string($value) ? $value : null;
    }
}
