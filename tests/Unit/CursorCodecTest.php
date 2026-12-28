<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Unit;

use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Cursor\CursorPayload;
use Ogmdev\InfiniteListingBundle\Exception\InvalidCursorException;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CursorCodecTest extends TestCase
{
    public function testACursorRoundTripsItsValuesIncludingNullsAndBinary(): void
    {
        $codec = new CursorCodec('secret');
        $payload = new CursorPayload('books', 'author', Direction::Desc, 'columns', [null, 'Title 07', 3, 1.5, true, "\x00\x80\xff"], "\x01\x9a\xfe", 50);

        $decoded = $codec->decode($codec->encode($payload), 'books', 'author', Direction::Desc);

        self::assertEquals($payload, $decoded);
    }

    public function testACursorIsOpaqueAndUrlSafe(): void
    {
        $cursor = new CursorCodec('secret')->encode(new CursorPayload('books', 'title', Direction::Asc, 'columns', ['Title / 01 + more'], 12, 25));

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $cursor);
    }

    /**
     * @return iterable<string, array{string, string, Direction}>
     */
    public static function otherSorts(): iterable
    {
        yield 'another listing' => ['documents', 'title', Direction::Asc];
        yield 'another sort' => ['books', 'author', Direction::Asc];
        yield 'another direction' => ['books', 'title', Direction::Desc];
    }

    #[DataProvider('otherSorts')]
    public function testACursorIsRefusedForAnotherSort(string $listing, string $sort, Direction $direction): void
    {
        $codec = new CursorCodec('secret');
        $cursor = $codec->encode(new CursorPayload('books', 'title', Direction::Asc, 'columns', ['Title 01'], 12, 25));

        $this->expectException(InvalidCursorException::class);
        $codec->decode($cursor, $listing, $sort, $direction);
    }

    public function testACursorSignedWithAnotherSecretIsRefused(): void
    {
        $cursor = new CursorCodec('secret')->encode(new CursorPayload('books', 'title', Direction::Asc, 'columns', ['Title 01'], 12, 25));

        $this->expectException(InvalidCursorException::class);
        new CursorCodec('another secret')->decode($cursor, 'books', 'title', Direction::Asc);
    }

    public function testATamperedPayloadIsRefused(): void
    {
        $codec = new CursorCodec('secret');
        [, $signature] = explode('.', $codec->encode(new CursorPayload('books', 'title', Direction::Asc, 'columns', ['Title 01'], 12, 25)));
        $forged = rtrim(strtr(base64_encode('{"l":"books","s":"title","d":"asc","c":"columns","v":["Title 99"],"i":12,"p":25}'), '+/', '-_'), '=');

        $this->expectException(InvalidCursorException::class);
        $codec->decode($forged.'.'.$signature, 'books', 'title', Direction::Asc);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedCursors(): iterable
    {
        yield 'empty' => [''];
        yield 'no signature' => ['eyJsIjoiYm9va3MifQ'];
        yield 'three parts' => ['a.b.c'];
        yield 'not base64url' => ['a+b.c/d'];
    }

    #[DataProvider('malformedCursors')]
    public function testAMalformedCursorIsRefused(string $cursor): void
    {
        $this->expectException(InvalidCursorException::class);
        new CursorCodec('secret')->decode($cursor, 'books', 'title', Direction::Asc);
    }
}
