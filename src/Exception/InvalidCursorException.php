<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Exception;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;

#[WithHttpStatus(Response::HTTP_UNPROCESSABLE_ENTITY)]
final class InvalidCursorException extends \RuntimeException
{
    public static function malformed(): self
    {
        return new self('The cursor is malformed.');
    }

    public static function forged(): self
    {
        return new self('The cursor signature does not match.');
    }

    public static function boundToAnotherSort(string $listing, string $sort, string $direction): self
    {
        return new self(\sprintf('The cursor does not belong to the listing "%s" sorted by "%s" %s.', $listing, $sort, $direction));
    }

    public static function boundToOtherColumns(): self
    {
        return new self('The columns of the sort have changed since the cursor was issued.');
    }

    public static function shapeMismatch(): self
    {
        return new self('The cursor does not carry one value per sort column.');
    }
}
