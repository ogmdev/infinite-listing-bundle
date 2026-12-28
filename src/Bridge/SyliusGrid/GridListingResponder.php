<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid;

use Ogmdev\InfiniteListingBundle\Http\ListingResponder;
use Ogmdev\InfiniteListingBundle\Twig\ListingView;
use Sylius\Component\Grid\Parameters;
use Sylius\Component\Grid\Provider\GridProviderInterface;
use Sylius\Component\Grid\View\GridViewFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class GridListingResponder
{
    public const string LISTING_TEMPLATE = '@OgmdevInfiniteListing/sylius/grid.html.twig';

    /**
     * @internal
     */
    public function __construct(
        private GridProviderInterface $grids,
        private GridViewFactoryInterface $views,
        private ListingResponder $responder,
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

        return $this->responder->render($listing, $pageTemplate, $listingTemplate, ['grid' => $gridView] + $context);
    }
}
