<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Listing;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Attribute\AsInfiniteListing;
use Ogmdev\InfiniteListingBundle\Attribute\Column;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;
use Ogmdev\InfiniteListingBundle\Listing\RowsDecorator;
use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Document;

#[AsInfiniteListing('documents', defaultSort: 'date', defaultDirection: Direction::Desc, batchSize: 10)]
#[SortKey('date', [new Column('COALESCE(d.documentDate, d.depositedAt)', nullable: false), 'd.depositedAt'])]
#[SortKey('label', 'd.label')]
#[SortKey('priority', 'd.priority')]
final readonly class DocumentListing implements ListingSource, RowsDecorator
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function queryBuilder(?object $criteria): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('d')->from(Document::class, 'd');
    }

    public function decorate(array $entities, ?object $criteria): array
    {
        return array_map(
            static fn (object $document): DocumentRow => $document instanceof Document
                ? new DocumentRow($document, $document->documentDate ?? $document->depositedAt)
                : throw new \LogicException('The documents listing reads documents.'),
            $entities,
        );
    }
}
