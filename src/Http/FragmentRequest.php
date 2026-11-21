<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\UX\Turbo\TurboBundle;

final readonly class FragmentRequest
{
    public const string STREAM_MEDIA_TYPE = TurboBundle::STREAM_MEDIA_TYPE;

    public static function isFragment(Request $request): bool
    {
        return $request->headers->has('Turbo-Frame') || self::acceptsStream($request);
    }

    public static function targetsFrame(Request $request, string $frameId): bool
    {
        return $request->headers->get('Turbo-Frame') === $frameId || self::acceptsStream($request);
    }

    private static function acceptsStream(Request $request): bool
    {
        return str_contains((string) $request->headers->get('Accept'), self::STREAM_MEDIA_TYPE);
    }
}
