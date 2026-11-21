<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Controller;

use Ogmdev\InfiniteListingBundle\Attribute\MapListing;
use Ogmdev\InfiniteListingBundle\Http\ListingRequest;
use Ogmdev\InfiniteListingBundle\Http\ListingResponder;
use Ogmdev\InfiniteListingBundle\Tests\Application\Listing\BookFilter;
use Ogmdev\InfiniteListingBundle\Tests\Application\Listing\BookListing;
use Ogmdev\InfiniteListingBundle\Tests\Application\Listing\DocumentListing;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
final readonly class DemoController
{
    public function __construct(
        private ListingResponder $listings,
        private Environment $twig,
    ) {
    }

    #[Route('/', name: 'demo_home')]
    public function home(): Response
    {
        return new Response($this->twig->render('home.html.twig'));
    }

    #[Route('/books', name: 'demo_books')]
    public function books(#[MapListing(BookListing::class)] ListingRequest $listing, #[MapQueryParameter] ?string $q = null): Response
    {
        $filter = new BookFilter($q);

        return $this->listings->respond($listing, $filter, 'books/index.html.twig', 'books/_listing.html.twig', ['query' => $q], $filter->isActive());
    }

    #[Route('/virtual-books', name: 'demo_virtual_books')]
    public function virtualBooks(#[MapListing('virtual-books')] ListingRequest $listing, #[MapQueryParameter] ?string $q = null): Response
    {
        $filter = new BookFilter($q);

        return $this->listings->respond($listing, $filter, 'books/virtual.html.twig', 'books/_virtual_listing.html.twig', ['query' => $q], $filter->isActive());
    }

    #[Route('/private/books', name: 'demo_private_books')]
    public function privateBooks(#[MapListing(BookListing::class)] ListingRequest $listing): Response
    {
        return $this->listings->respond($listing, null, 'books/index.html.twig', 'books/_listing.html.twig', ['query' => null]);
    }

    #[Route('/documents', name: 'demo_documents')]
    public function documents(#[MapListing(DocumentListing::class)] ListingRequest $listing): Response
    {
        return $this->listings->respond($listing, null, 'documents/index.html.twig', 'documents/_listing.html.twig');
    }

    #[Route('/login', name: 'demo_login')]
    public function login(): Response
    {
        return new Response($this->twig->render('security/login.html.twig'));
    }
}
