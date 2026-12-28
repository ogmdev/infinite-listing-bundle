<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Http;

use Ogmdev\InfiniteListingBundle\Attribute\MapListing;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * @internal
 */
final readonly class ListingRequestValueResolver implements ValueResolverInterface
{
    public function __construct(
        private ListingRegistry $listings,
        private ListingRequestFactory $requests,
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

        return [$this->requests->create($request, $definition, $this->listings->source($definition->name), $sort, $direction, $request->query->all())];
    }

    private function stringParameter(Request $request, string $name): ?string
    {
        $value = $request->query->all()[$name] ?? null;

        return \is_string($value) ? $value : null;
    }
}
