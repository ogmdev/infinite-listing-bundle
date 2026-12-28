<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Functional;

use Dom\Element;
use Dom\HTMLDocument;
use Ogmdev\InfiniteListingBundle\Tests\Application\Fixtures\DemoFixtures;
use Ogmdev\InfiniteListingBundle\Tests\Support\Html;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ListingHttpTest extends WebTestCase
{
    private const string STREAM = 'text/vnd.turbo-stream.html';
    private const string VALUE = 'data-ogmdev--infinite-listing-bundle--listing-';

    public static function setUpBeforeClass(): void
    {
        self::bootKernel();
        self::fixtures()->reset();
        self::ensureKernelShutdown();
    }

    public function testThePageRendersTheFirstBatchWithItsTotalAndRowIndexes(): void
    {
        $client = $this->client();
        $page = $this->get($client, '/books');

        self::assertStringStartsWith('text/html', (string) $client->getResponse()->headers->get('Content-Type'));
        self::assertCount(25, $page->querySelectorAll('#books-rows > tr'));
        self::assertSame('601', Html::one($page, 'table')->getAttribute('aria-rowcount'));
        self::assertSame('2', Html::one($page, '#books-rows > tr')->getAttribute('aria-rowindex'));
        self::assertSame('ascending', Html::one($page, 'th[data-sort-key="title"]')->getAttribute('aria-sort'));
        self::assertNull($page->querySelector('th[data-sort-key="author"][aria-sort]'));
        self::assertSame('/books?sort=title&direction=desc', Html::one($page, 'th[data-sort-key="title"] a')->getAttribute('href'));
        self::assertSame('lazy', Html::one($page, 'turbo-frame#books-next')->getAttribute('loading'));
        self::assertSame('false', Html::one($page, '[data-infinite-listing="books"]')->getAttribute('aria-busy'));
        self::assertSame('600', Html::one($page, '[data-infinite-listing="books"]')->getAttribute(self::VALUE.'total-value'));
        self::assertSame('fr-FR', Html::one($page, '[data-infinite-listing="books"]')->getAttribute(self::VALUE.'locale-value'));
        self::assertNotNull($page->querySelector('[role="status"][aria-live="polite"]'));
        self::assertSame('Réessayer', trim(Html::one($page, 'button[hidden]')->textContent ?? ''));
    }

    public function testTheRenderedHtmlCarriesNoInlineStyleNorScript(): void
    {
        $client = $this->client();
        $client->request('GET', '/books');
        $html = (string) $client->getResponse()->getContent();

        self::assertDoesNotMatchRegularExpression('/\sstyle=/i', $html);
        self::assertDoesNotMatchRegularExpression('/<script(?![^>]*\snonce=)/i', $html);
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+=/i', $html);
    }

    public function testFollowingTheSentinelWalksTheWholeListOnceWithoutCounting(): void
    {
        $client = $this->client();
        $page = $this->get($client, '/books?sort=published&direction=desc');
        $ids = Html::ids($page, '#books-rows > tr');
        $next = Html::one($page, 'turbo-frame#books-next')->getAttribute('src');
        $batches = 0;

        while (null !== $next) {
            $stream = $this->fragment($client, $next, 'books-next');
            $append = $stream->querySelectorAll('turbo-stream[action="append"][target="books-rows"]');
            self::assertCount(1, $append);
            self::assertStringNotContainsString('aria-rowcount', (string) $client->getResponse()->getContent());
            $ids = [...$ids, ...Html::ids(Html::templateContent(Html::one($stream, 'turbo-stream[target="books-rows"] template')), 'tr')];
            $next = $this->nextUrl($stream, 'books-next');
            ++$batches;
        }

        self::assertCount(DemoFixtures::BOOKS, $ids);
        self::assertSame($ids, array_values(array_unique($ids)));
        self::assertSame((int) ceil(DemoFixtures::BOOKS / 25) - 1, $batches);
        self::assertNotNull($stream->querySelector('turbo-stream[action="remove"][target="books-next"]'));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function pageRequests(): iterable
    {
        yield 'the redirect of a form submitted by Turbo' => [['HTTP_ACCEPT' => self::STREAM.', text/html, application/xhtml+xml']];
        yield 'a frame of the application' => [['HTTP_TURBO_FRAME' => 'sidebar']];
        yield 'the pager of another listing' => [['HTTP_TURBO_FRAME' => 'documents-next']];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('pageRequests')]
    public function testOnlyThePagerOfTheListingGetsABatch(array $server): void
    {
        $client = $this->client();
        $client->request('GET', '/books', server: $server);

        self::assertStringStartsWith('text/html', (string) $client->getResponse()->headers->get('Content-Type'));
        self::assertSame('Turbo-Frame', $client->getResponse()->headers->get('Vary'));
    }

    public function testACursorOpenedAsAPageStartsAtTheFirstRow(): void
    {
        $client = $this->client();
        $first = $this->get($client, '/books');
        $next = (string) Html::one($first, 'turbo-frame#books-next')->getAttribute('src');

        foreach ([$next, str_replace('cursor=', 'until=', $next)] as $url) {
            self::assertSame(Html::ids($first, '#books-rows > tr'), Html::ids($this->get($client, $url), '#books-rows > tr'));
        }
    }

    public function testACursorOfAnotherSortIsRefusedWith422(): void
    {
        $client = $this->client();
        $next = (string) Html::one($this->get($client, '/books'), 'turbo-frame#books-next')->getAttribute('src');

        $client->request('GET', str_replace('sort=title', 'sort=author', $next), server: ['HTTP_TURBO_FRAME' => 'books-next']);
        self::assertResponseStatusCodeSame(422);

        $client->request('GET', '/books?cursor=forged.cursor', server: ['HTTP_TURBO_FRAME' => 'books-next']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testAnUnauthenticatedFragmentGets401AndAPageIsRedirected(): void
    {
        $client = $this->client();

        $client->request('GET', '/private/books', server: ['HTTP_TURBO_FRAME' => 'books-next']);
        self::assertResponseStatusCodeSame(401);

        $client->request('GET', '/private/books');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testFiltersKeepTheirStateInTheNextUrlAndExplainAnEmptyResult(): void
    {
        $client = $this->client();
        $next = (string) Html::one($this->get($client, '/books?q=author+0'), 'turbo-frame#books-next')->getAttribute('src');
        self::assertStringContainsString('q=author%200', $next);
        self::assertStringContainsString('cursor=', $next);

        $page = $this->get($client, '/books?q=nothing+matches');
        self::assertSame('Aucun résultat ne correspond à ces critères.', trim(Html::one($page, '[data-infinite-listing-empty="no-results"]')->textContent ?? ''));
        self::assertNull($page->querySelector('table'));
    }

    public function testAnEmptyListSaysThereIsNoData(): void
    {
        self::fixtures()->reset(0, 0);

        try {
            $page = $this->get($this->client(), '/documents');
            self::assertSame('Aucune donnée.', trim(Html::one($page, '[data-infinite-listing-empty="no-data"]')->textContent ?? ''));
        } finally {
            self::fixtures()->reset();
        }
    }

    public function testADivLayoutWithUuidsAndDecoratedRowsWalksWithoutTotal(): void
    {
        $client = $this->client();
        $page = $this->get($client, '/documents');
        self::assertCount(10, $page->querySelectorAll('#documents-rows > [role="row"]'));
        self::assertSame('-1', Html::one($page, '[role="table"]')->getAttribute('aria-rowcount'));
        self::assertSame('-1', Html::one($page, '[data-infinite-listing="documents"]')->getAttribute(self::VALUE.'total-value'));
        self::assertNotNull($page->querySelector('template['.self::VALUE.'target="spacer"]'));
        self::assertSame('/documents?sort=label&direction=desc', Html::one($page, '[data-sort-key="label"] a')->getAttribute('href'));

        $ids = Html::ids($page, '#documents-rows > [role="row"]');
        $next = Html::one($page, 'turbo-frame#documents-next')->getAttribute('src');
        $totals = [];
        while (null !== $next) {
            $stream = $this->fragment($client, $next, 'documents-next');
            $totals[] = Html::one($stream, 'turbo-stream[target="documents-rows"]')->getAttribute('data-total');
            $ids = [...$ids, ...Html::ids(Html::templateContent(Html::one($stream, 'turbo-stream[target="documents-rows"] template')), '[role="row"]')];
            $next = $this->nextUrl($stream, 'documents-next');
        }

        self::assertCount(DemoFixtures::DOCUMENTS, $ids);
        self::assertSame($ids, array_values(array_unique($ids)));
        self::assertSame((string) DemoFixtures::DOCUMENTS, array_pop($totals));
        self::assertSame([null], array_values(array_unique($totals)));
    }

    public function testUntilReloadsTheLoadedRowsAndRestoresTheSentinel(): void
    {
        $client = $this->client();
        $lastCursor = (string) Html::one($this->get($client, '/books'), '[data-infinite-listing="books"]')->getAttribute(self::VALUE.'last-cursor-value');

        $client->request('GET', '/books?sort=title&direction=asc&until='.$lastCursor, server: ['HTTP_TURBO_FRAME' => 'books-next']);
        $stream = Html::parse((string) $client->getResponse()->getContent());

        self::assertCount(25, Html::templateContent(Html::one($stream, 'turbo-stream[action="update"][target="books-rows"] template'))->querySelectorAll('tr'));
        self::assertNotNull($stream->querySelector('turbo-stream[action="update"][target="books-more"]'));
    }

    private function get(KernelBrowser $client, string $url): HTMLDocument
    {
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return Html::parse((string) $client->getResponse()->getContent());
    }

    private function fragment(KernelBrowser $client, string $url, string $frame): HTMLDocument
    {
        $client->request('GET', $url, server: ['HTTP_TURBO_FRAME' => $frame]);
        self::assertResponseIsSuccessful();
        self::assertSame(self::STREAM.'; charset=UTF-8', $client->getResponse()->headers->get('Content-Type'));

        return Html::parse((string) $client->getResponse()->getContent());
    }

    private function nextUrl(HTMLDocument $stream, string $frame): ?string
    {
        $replace = $stream->querySelector(\sprintf('turbo-stream[action="replace"][target="%s"] template', $frame));

        return $replace instanceof Element ? Html::one(Html::templateContent($replace), 'turbo-frame')->getAttribute('src') : null;
    }

    private function client(): KernelBrowser
    {
        self::ensureKernelShutdown();

        return self::createClient();
    }

    private static function fixtures(): DemoFixtures
    {
        $fixtures = self::getContainer()->get(DemoFixtures::class);
        \assert($fixtures instanceof DemoFixtures);

        return $fixtures;
    }
}
