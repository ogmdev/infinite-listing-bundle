<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Controller;

use Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid\GridListingResponder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class GridController
{
    public function __construct(
        private ?GridListingResponder $grids = null,
    ) {
    }

    #[Route('/grid/books', name: 'demo_grid_books')]
    public function books(Request $request): Response
    {
        if (!$this->grids instanceof GridListingResponder) {
            throw new NotFoundHttpException('The Sylius grid bridge is disabled in this demo.');
        }

        return $this->grids->respond($request, 'demo_books', 'books/grid.html.twig');
    }
}
