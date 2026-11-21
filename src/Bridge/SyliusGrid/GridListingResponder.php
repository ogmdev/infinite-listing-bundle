<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid;

use Ogmdev\InfiniteListingBundle\Http\FragmentRequest;
use Ogmdev\InfiniteListingBundle\Twig\ListingView;
use Sylius\Component\Grid\Parameters;
use Sylius\Component\Grid\Provider\GridProviderInterface;
use Sylius\Component\Grid\View\GridViewFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final readonly class GridListingResponder
{
    public const string LISTING_TEMPLATE = '@InfiniteListing/sylius/grid.html.twig';

    public function __construct(
        private GridProviderInterface $grids,
        private GridViewFactoryInterface $views,
        private Environment $twig,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function respond(Request $request, string $grid, string $pageTemplate, string $listingTemplate = self::LISTING_TEMPLATE, array $context = []): Response
    {
        $gridView = $this->views->create($this->grids->get($grid), new Parameters($request->query->all()));
        $listing = $gridView->getData();
        if (!$listing instanceof ListingView) {
            throw new \LogicException(\sprintf('The grid "%s" must use the "%s" driver.', $grid, KeysetDriver::NAME));
        }

        $context['grid'] = $gridView;
        $context['listing'] = $listing;

        if ($listing->fragment()) {
            return new Response($this->twig->render($listingTemplate, $context), Response::HTTP_OK, [
                'Content-Type' => FragmentRequest::STREAM_MEDIA_TYPE.'; charset=utf-8',
                'Cache-Control' => 'private, no-store',
                'Vary' => 'Accept, Turbo-Frame',
            ]);
        }

        return new Response($this->twig->render($pageTemplate, $context), Response::HTTP_OK, ['Vary' => 'Accept, Turbo-Frame']);
    }
}
