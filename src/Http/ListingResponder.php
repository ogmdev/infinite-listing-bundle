<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Http;

use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Ogmdev\InfiniteListingBundle\Listing\RowsDecorator;
use Ogmdev\InfiniteListingBundle\Twig\ListingView;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\UX\Turbo\TurboStreamResponse;
use Twig\Environment;

final readonly class ListingResponder
{
    /**
     * @internal
     */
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
        $status = Response::HTTP_OK;
        foreach ($context as $name => $value) {
            if (!$value instanceof FormInterface) {
                continue;
            }
            if ($value->isSubmitted() && !$value->isValid()) {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            }
            $context[$name] = $value->createView();
        }
        $context['listing'] = $listing;

        if ($listing->fragment()) {
            return new TurboStreamResponse($this->twig->render($listingTemplate, $context), headers: [
                'Cache-Control' => 'private, no-store',
                'Vary' => FragmentRequest::FRAME_HEADER,
            ]);
        }

        return new Response($this->twig->render($pageTemplate, $context), $status, ['Vary' => FragmentRequest::FRAME_HEADER]);
    }
}
