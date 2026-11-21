<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Http;

use Ogmdev\InfiniteListingBundle\Cursor\InvalidCursor;
use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Ogmdev\InfiniteListingBundle\Listing\RowsDecorator;
use Ogmdev\InfiniteListingBundle\Twig\ListingView;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Twig\Environment;

final readonly class ListingResponder
{
    public function __construct(
        private KeysetPaginator $paginator,
        private Environment $twig,
    ) {
    }

    public function view(ListingRequest $listing, ?object $criteria = null, bool $filtered = false): ListingView
    {
        $source = $listing->source;

        try {
            $batch = $this->paginator->fetch($listing->definition, $source->queryBuilder($criteria), $listing->window(), $source instanceof RowsDecorator ? $source : null, $criteria);
        } catch (InvalidCursor $invalid) {
            throw new UnprocessableEntityHttpException($invalid->getMessage(), $invalid);
        }

        return new ListingView($listing, $batch, $filtered);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function respond(
        ListingRequest $listing,
        ?object $criteria,
        string $pageTemplate,
        string $listingTemplate,
        array $context = [],
        bool $filtered = false,
    ): Response {
        $view = $this->view($listing, $criteria, $filtered);
        $context['listing'] = $view;

        if ($listing->fragment) {
            return new Response($this->twig->render($listingTemplate, $context), Response::HTTP_OK, [
                'Content-Type' => FragmentRequest::STREAM_MEDIA_TYPE.'; charset=utf-8',
                'Cache-Control' => 'private, no-store',
                'Vary' => 'Accept, Turbo-Frame',
            ]);
        }

        return new Response($this->twig->render($pageTemplate, $context), Response::HTTP_OK, [
            'Vary' => 'Accept, Turbo-Frame',
        ]);
    }
}
