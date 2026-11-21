<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Listing;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Book;

final readonly class BookQuery
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function filtered(?object $criteria): QueryBuilder
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()->select('b')->from(Book::class, 'b');
        if ($criteria instanceof BookFilter && $criteria->isActive()) {
            $queryBuilder
                ->andWhere('LOWER(b.title) LIKE :query OR LOWER(b.author) LIKE :query')
                ->setParameter('query', '%'.mb_strtolower(trim((string) $criteria->query)).'%');
        }

        return $queryBuilder;
    }
}
