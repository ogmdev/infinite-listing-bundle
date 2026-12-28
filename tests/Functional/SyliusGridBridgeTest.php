<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Functional;

use Dom\Element;
use Dom\HTMLDocument;
use Ogmdev\InfiniteListingBundle\Tests\Application\Fixtures\DemoFixtures;
use Ogmdev\InfiniteListingBundle\Tests\Support\Html;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SyliusGridBridgeTest extends WebTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootKernel();
        $fixtures = self::getContainer()->get(DemoFixtures::class);
        \assert($fixtures instanceof DemoFixtures);
        $fixtures->reset();
        self::ensureKernelShutdown();
    }

    public function testTheGridKeepsItsSortingAndFiltersAndWalksByKeyset(): void
    {
        $client = self::createClient();
        $client->request('GET', '/grid/books?sorting[author]=desc&criteria[search][type]=contains&criteria[search][value]=Author 1');
        self::assertResponseIsSuccessful();
        $page = Html::parse((string) $client->getResponse()->getContent());

        self::assertSame('descending', Html::one($page, 'th[data-sort-key="author"]')->getAttribute('aria-sort'));
        $authors = [];
        foreach ($page->querySelectorAll('#grid-books-rows > tr > td:nth-child(2)') as $cell) {
            $authors[] = trim($cell->textContent ?? '');
        }
        self::assertCount(25, $authors);
        self::assertSame('Author 16', $authors[0]);

        $ids = Html::ids($page, '#grid-books-rows > tr');
        $next = Html::one($page, 'turbo-frame#grid-books-next')->getAttribute('src');
        self::assertStringContainsString('sorting%5Bauthor%5D=desc', (string) $next);
        $client->request('GET', (string) $next);
        self::assertSame($ids, Html::ids(Html::parse((string) $client->getResponse()->getContent()), '#grid-books-rows > tr'));
        while (null !== $next) {
            $stream = $this->fragment($client, $next);
            $content = Html::templateContent(Html::one($stream, 'turbo-stream[target="grid-books-rows"] template'));
            $ids = [...$ids, ...Html::ids($content, 'tr')];
            foreach ($content->querySelectorAll('tr > td:nth-child(2)') as $cell) {
                $authors[] = trim($cell->textContent ?? '');
            }
            $replace = $stream->querySelector('turbo-stream[action="replace"][target="grid-books-next"] template');
            $next = $replace instanceof Element ? Html::one(Html::templateContent($replace), 'turbo-frame')->getAttribute('src') : null;
        }

        $expected = array_filter(range(0, DemoFixtures::BOOKS - 1), static fn (int $index): bool => 0 !== $index % 3 && str_starts_with(\sprintf('Author %02d', $index % 17), 'Author 1'));
        self::assertCount(\count($expected), $ids);
        self::assertSame($ids, array_values(array_unique($ids)));
        $sorted = $authors;
        rsort($sorted, \SORT_STRING);
        self::assertSame($sorted, $authors);
    }

    private function fragment(KernelBrowser $client, string $url): HTMLDocument
    {
        $client->request('GET', $url, server: ['HTTP_TURBO_FRAME' => 'grid-books-next']);
        self::assertResponseIsSuccessful();
        self::assertSame('text/vnd.turbo-stream.html; charset=UTF-8', $client->getResponse()->headers->get('Content-Type'));

        return Html::parse((string) $client->getResponse()->getContent());
    }
}
