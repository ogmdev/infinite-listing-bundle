<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Twig;

use Twig\Attribute\AsTwigFunction;

/**
 * @internal
 */
final readonly class ListingAttributes
{
    #[AsTwigFunction('infinite_listing_row_attributes', isSafe: ['html'])]
    public static function rowAttributes(ListingView $listing, int $index): string
    {
        $attributes = \sprintf('id="%s"', htmlspecialchars($listing->rowId($index), \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'));
        $rowIndex = $listing->ariaRowIndex($index);
        if (null !== $rowIndex) {
            $attributes .= \sprintf(' aria-rowindex="%d"', $rowIndex);
        }

        return $attributes;
    }
}
