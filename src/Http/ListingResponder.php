<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Http;

use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Ogmdev\InfiniteListingBundle\Listing\RowsDecorator;
use Ogmdev\InfiniteListingBundle\Twig\ListingView;
use Symfony\Component\HttpFoundation\Response;
use Symfony\UX\Turbo\TurboStreamResponse;
use Twig\Environment;

final readonly class ListingResponder
{
    private const string NEGOTIATED_ON = 'Accept, Turbo-Frame';

    public function __construct(
        private KeysetPaginator $paginator,
        private Environment $twig,
    ) {
    }

    public function view(ListingRequest $listing, ?object $criteria = null, bool $filtered = false): ListingView
    {
        $source = $listing->source;
        $batch = $this->paginator->fetch($listing->definition, $source->queryBuilder($criteria), $listing->window());
        if ($source instanceof RowsDecorator) {
            $batch = $batch->withRows($source->decorate($batch->rows, $criteria));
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
        return $this->render($this->view($listing, $criteria, $filtered), $pageTemplate, $listingTemplate, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(ListingView $listing, string $pageTemplate, string $listingTemplate, array $context = []): Response
    {
        $context['listing'] = $listing;

        if ($listing->fragment()) {
            return new TurboStreamResponse($this->twig->render($listingTemplate, $context), headers: [
                'Cache-Control' => 'private, no-store',
                'Vary' => self::NEGOTIATED_ON,
            ]);
        }

        return new Response($this->twig->render($pageTemplate, $context), headers: ['Vary' => self::NEGOTIATED_ON]);
    }
}
