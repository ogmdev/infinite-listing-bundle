<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Unit;

use Ogmdev\InfiniteListingBundle\Security\FragmentUnauthorizedEntryPoint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final class FragmentUnauthorizedEntryPointTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function requests(): iterable
    {
        yield 'a lazy frame' => [['HTTP_TURBO_FRAME' => 'books-next'], Response::HTTP_UNAUTHORIZED];
        yield 'a stream fetch' => [['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html'], Response::HTTP_UNAUTHORIZED];
        yield 'a page' => [['HTTP_ACCEPT' => 'text/html'], Response::HTTP_FOUND];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('requests')]
    public function testAFragmentIsAnswered401AndAPageIsRedirected(array $server, int $status): void
    {
        $entryPoint = new FragmentUnauthorizedEntryPoint(new class implements AuthenticationEntryPointInterface {
            public function start(Request $request, ?AuthenticationException $authException = null): RedirectResponse
            {
                return new RedirectResponse('https://identity.example/authorize');
            }
        });

        self::assertSame($status, $entryPoint->start(Request::create('/books', server: $server))->getStatusCode());
    }
}
