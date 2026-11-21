<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Listing;

use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Document;

final readonly class DocumentRow
{
    public function __construct(
        public Document $document,
        public \DateTimeImmutable $sortedOn,
    ) {
    }
}
