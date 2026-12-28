<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Integration;

use Ogmdev\InfiniteListingBundle\Http\ListingRequest;
use Ogmdev\InfiniteListingBundle\Http\ListingResponder;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Ogmdev\InfiniteListingBundle\Tests\Application\Fixtures\DemoFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Response;

final class ListingResponderFormTest extends KernelTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootKernel();
        $fixtures = self::getContainer()->get(DemoFixtures::class);
        \assert($fixtures instanceof DemoFixtures);
        $fixtures->reset();
        self::ensureKernelShutdown();
    }

    /**
     * @return iterable<string, array{bool, bool, int}>
     */
    public static function responses(): iterable
    {
        yield 'a page with a valid form' => [false, true, Response::HTTP_OK];
        yield 'a page with an invalid form' => [false, false, Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'a batch, whose 422 would mean a refused cursor' => [true, false, Response::HTTP_OK];
    }

    #[DataProvider('responses')]
    public function testAFormIsRenderedAsItsViewAndAnInvalidOneAnswers422OnThePage(bool $fragment, bool $valid, int $status): void
    {
        $listings = self::getContainer()->get('ogmdev_infinite_listing.registry');
        $responder = self::getContainer()->get('ogmdev_infinite_listing.responder');
        \assert($listings instanceof ListingRegistry && $responder instanceof ListingResponder);
        $request = new ListingRequest($listings->definition('books'), $listings->source('books'), 'title', Direction::Asc, null, null, $fragment, '/books', []);
        $form = Forms::createFormFactory()->createNamed('filter');
        $form->submit([]);
        if (!$valid) {
            $form->addError(new FormError('refused'));
        }

        $response = $responder->respond($request, null, 'books/form.html.twig', 'books/form.html.twig', ['form' => $form]);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame('filter: 25', trim((string) $response->getContent()));
    }
}
