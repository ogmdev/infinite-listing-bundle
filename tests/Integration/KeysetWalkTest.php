<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Integration;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Attribute\Column;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Exception\InvalidCursorException;
use Ogmdev\InfiniteListingBundle\Keyset\ColumnResolver;
use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Ogmdev\InfiniteListingBundle\Keyset\ResolvedColumn;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;
use Ogmdev\InfiniteListingBundle\Tests\Application\Doctrine\PriorityType;
use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Book;
use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Document;
use Ogmdev\InfiniteListingBundle\Tests\Application\Fixtures\DemoFixtures;
use Ogmdev\InfiniteListingBundle\Tests\Support\ListingWalker;
use Ogmdev\InfiniteListingBundle\Tests\Support\ReferenceOrder;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class KeysetWalkTest extends KernelTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootKernel();
        self::fixtures()->reset();
        self::ensureKernelShutdown();
    }

    /**
     * @return iterable<string, array{string, string, Direction, int}>
     */
    public static function walks(): iterable
    {
        foreach (['title', 'author', 'published', 'rating', 'author-rating'] as $sort) {
            foreach (Direction::cases() as $direction) {
                foreach ([1, 7, 25] as $batchSize) {
                    yield \sprintf('books by %s %s in batches of %d', $sort, $direction->value, $batchSize) => ['books', $sort, $direction, $batchSize];
                }
            }
        }
        foreach (['date', 'label', 'priority'] as $sort) {
            foreach (Direction::cases() as $direction) {
                foreach ([1, 7] as $batchSize) {
                    yield \sprintf('documents by %s %s in batches of %d', $sort, $direction->value, $batchSize) => ['documents', $sort, $direction, $batchSize];
                }
            }
        }
    }

    #[DataProvider('walks')]
    public function testWalkVisitsEveryRowOnceInTheReferenceOrder(string $listing, string $sort, Direction $direction, int $batchSize): void
    {
        $walker = $this->walker();
        $walk = $walker->walk($walker->definition($listing, $batchSize), $sort, $direction);

        self::assertSame($this->expectedIds($listing, $sort, $direction), $walk['ids']);
        self::assertSame(max(1, (int) ceil(\count($walk['ids']) / $batchSize)), $walk['batches']);
    }

    public function testRowsInsertedDuringTheWalkAreNeitherDuplicatedNorSkippedAfterTheCursor(): void
    {
        $walker = $this->walker();
        $definition = $walker->definition('books', 25);
        $first = $walker->batch($definition, 'title', Direction::Asc);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface);
        $before = new Book('Title 00', 'Late author');
        $after = new Book('Title 49', 'Late author');
        $entityManager->persist($before);
        $entityManager->persist($after);
        $entityManager->flush();

        try {
            $ids = $first->rowIds;
            $cursor = $first->nextCursor;
            while (null !== $cursor) {
                $batch = $walker->batch($definition, 'title', Direction::Asc, $cursor);
                $ids = [...$ids, ...$batch->rowIds];
                $cursor = $batch->nextCursor;
            }

            self::assertSame($ids, array_values(array_unique($ids)));
            self::assertContains((string) $after->id, $ids);
            self::assertNotContains((string) $before->id, $ids);
            self::assertCount(DemoFixtures::BOOKS + 1, $ids);
        } finally {
            $entityManager->remove($entityManager->find(Book::class, $before->id) ?? $before);
            $entityManager->remove($entityManager->find(Book::class, $after->id) ?? $after);
            $entityManager->flush();
        }
    }

    /**
     * @return iterable<string, array{string, Direction, int, bool, bool}>
     */
    public static function loadedBatches(): iterable
    {
        yield 'author, cursor among the authors' => ['author', Direction::Desc, 3, false, false];
        yield 'author, NULLs last, cursor among the books without author' => ['author', Direction::Desc, 17, true, true];
        yield 'rating, NULLs first, cursor among the ratings' => ['rating', Direction::Asc, 6, false, true];
    }

    #[DataProvider('loadedBatches')]
    public function testUntilReloadsEveryLoadedRowInOneBatch(string $sort, Direction $direction, int $loadedBatches, bool $cursorOnNull, bool $crossesSegments): void
    {
        $walker = $this->walker();
        $definition = $walker->definition('books', 25);
        $batch = $walker->batch($definition, $sort, $direction);
        $ids = $batch->rowIds;
        for ($batchIndex = 1; $batchIndex < $loadedBatches; ++$batchIndex) {
            $batch = $walker->batch($definition, $sort, $direction, $batch->nextCursor);
            $ids = [...$ids, ...$batch->rowIds];
        }
        $reloaded = $walker->batch($definition, $sort, $direction, until: $batch->lastCursor);
        $sortValues = array_map(
            static fn (mixed $book): mixed => $book instanceof Book ? ('author' === $sort ? $book->author : $book->rating) : throw new \LogicException('The books listing reads books.'),
            $reloaded->rows,
        );

        self::assertSame($cursorOnNull, [null] === \array_slice($sortValues, -1));
        self::assertSame($crossesSegments, \in_array(null, $sortValues, true) && [] !== array_filter($sortValues, static fn (mixed $value): bool => null !== $value));
        self::assertSame($ids, $reloaded->rowIds);
        self::assertSame($batch->lastCursor, $reloaded->nextCursor);
        self::assertSame(0, $reloaded->offset);
    }

    public function testABatchSeeksWithinTheRowsSharingTheLeadingValue(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $queries = self::getContainer()->get('doctrine.debug_data_holder');
        \assert($entityManager instanceof EntityManagerInterface && $queries instanceof DebugDataHolder);
        $connection = $entityManager->getConnection();
        [$explain, $seek] = match (true) {
            $connection->getDatabasePlatform() instanceof PostgreSQLPlatform => ['EXPLAIN ', '/Index Cond: .*ROW\(.*author.*title.*id\) > ROW\(/'],
            $connection->getDatabasePlatform() instanceof SQLitePlatform => ['EXPLAIN QUERY PLAN ', '/USING INDEX demo_book_author \(\(author,title\)>\(\?,\?\)\)/'],
            default => self::markTestSkipped('MySQL and MariaDB seek with the boolean condition.'),
        };
        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $connection->executeStatement('SET enable_seqscan = off');
            $connection->executeStatement('SET enable_bitmapscan = off');
        }

        $walker = $this->walker();
        $definition = $walker->definition('books', 7);
        $first = $walker->batch($definition, 'author', Direction::Asc);
        $queries->reset();
        $walker->batch($definition, 'author', Direction::Asc, $first->nextCursor);
        /** @var list<array{sql: string, params: list<mixed>, types: list<ParameterType>}> $recorded */
        $recorded = $queries->getData()['default'] ?? [];

        self::assertCount(1, $recorded);
        $plan = $connection->executeQuery($explain.$recorded[0]['sql'], $recorded[0]['params'], $recorded[0]['types'])->fetchAllNumeric();
        self::assertMatchesRegularExpression($seek, var_export($plan, true));
    }

    public function testOnlyTheFieldsOfTheListedEntityBelongToItsTable(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface);
        $query = $entityManager->createQueryBuilder()->select('b')->from(Book::class, 'b')->innerJoin(Document::class, 'd', 'WITH', 'd.label = b.title');

        $columns = new ColumnResolver()->resolve($query, [new Column('b.title'), new Column('d.label'), new Column('COALESCE(b.author, d.label)')]);

        self::assertSame([true, false, false], array_map(static fn (ResolvedColumn $column): bool => $column->inListedTable, $columns));
    }

    /**
     * @return iterable<string, array{\Closure(QueryBuilder): QueryBuilder, bool}>
     */
    public static function joinedCollections(): iterable
    {
        yield 'fetched' => [static fn (QueryBuilder $query): QueryBuilder => $query->leftJoin('b.chapters', 'c')->addSelect('c'), true];
        yield 'fetched one row per entity' => [static fn (QueryBuilder $query): QueryBuilder => $query->leftJoin('b.chapters', 'c', Join::WITH, 'c.id = 1')->addSelect('c'), false];
        yield 'counted' => [static fn (QueryBuilder $query): QueryBuilder => $query->leftJoin('b.chapters', 'c')->addSelect('COUNT(c.id) AS chapters')->groupBy('b.id'), false];
        yield 'filtered on' => [static fn (QueryBuilder $query): QueryBuilder => $query->leftJoin('b.chapters', 'c')->distinct(), false];
    }

    /**
     * @param \Closure(QueryBuilder): QueryBuilder $use
     */
    #[DataProvider('joinedCollections')]
    public function testOnlyAWholeFetchedCollectionIsRefused(\Closure $use, bool $refused): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface);
        $query = $use($entityManager->createQueryBuilder()->select('b')->from(Book::class, 'b'));

        if ($refused) {
            $this->expectException(\LogicException::class);
            $this->expectExceptionMessageIsOrContains('selects the joined collection "c"');
        }

        self::assertCount(1, new ColumnResolver()->resolve($query, [new Column('b.title')]));
    }

    public function testASmallFloatIsRefusedOnlyWhereItIsReadBackRounded(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface);
        $query = $entityManager->createQueryBuilder()->select('b')->from(Book::class, 'b');

        if ($entityManager->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->expectException(\LogicException::class);
            $this->expectExceptionMessageIsOrContains('is a "smallfloat"');
        }

        self::assertCount(1, new ColumnResolver()->resolve($query, [new Column('COALESCE(b.rating, 0)', type: Types::SMALLFLOAT)]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function changedColumns(): iterable
    {
        yield 'of another type' => ['b.publishedAt'];
        yield 'of the same type' => ['b.author'];
    }

    #[DataProvider('changedColumns')]
    public function testACursorIssuedBeforeTheColumnsOfItsSortChangedIsRefused(string $column): void
    {
        $walker = $this->walker();
        $cursor = $walker->batch($walker->definition('books'), 'title', Direction::Asc)->nextCursor;
        $changed = $walker->definition('books', sortKeys: ['title' => new SortKey('title', $column)]);

        $this->expectException(InvalidCursorException::class);
        $walker->batch($changed, 'title', Direction::Asc, $cursor);
    }

    public function testTheTotalIsCountedOnlyWhenAsked(): void
    {
        $walker = $this->walker();
        $definition = $walker->definition('books');

        self::assertSame(DemoFixtures::BOOKS, $walker->batch($definition, 'title', Direction::Asc, withTotal: true)->total);
        self::assertNull($walker->batch($definition, 'title', Direction::Asc)->total);
        self::assertSame(1, $this->executedCounts());
    }

    public function testAListReadToItsEndGivesItsTotalWithoutCounting(): void
    {
        $walker = $this->walker();
        $whole = $walker->batch($walker->definition('books', DemoFixtures::BOOKS), 'title', Direction::Asc, withTotal: true);
        $definition = $walker->definition('books', DemoFixtures::BOOKS - 1);
        $first = $walker->batch($definition, 'title', Direction::Asc);
        $last = $walker->batch($definition, 'title', Direction::Asc, $first->nextCursor);

        self::assertSame(DemoFixtures::BOOKS, $whole->total);
        self::assertNull($first->total);
        self::assertSame(DemoFixtures::BOOKS, $last->total);
        self::assertSame(0, $this->executedCounts());
    }

    public function testAReloadWhoseRowsAreAllGoneResumesAtTheRowsThatFollow(): void
    {
        $walker = $this->walker();
        $definition = $walker->definition('books', 1);
        $first = $walker->batch($definition, 'title', Direction::Asc);
        $second = $walker->batch($definition, 'title', Direction::Asc, $first->nextCursor);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface);
        $entityManager->createQuery(\sprintf('DELETE FROM %s b WHERE b.id = :id', Book::class))->execute(['id' => $first->rowIds[0]]);

        try {
            $reloaded = $walker->batch($definition, 'title', Direction::Asc, until: $first->lastCursor);

            self::assertSame([], $reloaded->rowIds);
            self::assertNull($reloaded->total);
            self::assertNotNull($reloaded->nextCursor);

            $resumed = $walker->batch($definition, 'title', Direction::Asc, $reloaded->nextCursor);

            self::assertSame($second->rowIds, $resumed->rowIds);
            self::assertSame(0, $resumed->offset);
        } finally {
            $entityManager->clear();
            self::fixtures()->reset();
        }
    }

    public function testTheBatchReadsOneRowMoreToKnowWhetherItEnds(): void
    {
        $walker = $this->walker();
        $exact = $walker->batch($walker->definition('books', DemoFixtures::BOOKS), 'title', Direction::Asc);
        $short = $walker->batch($walker->definition('books', DemoFixtures::BOOKS - 1), 'title', Direction::Asc);

        self::assertCount(DemoFixtures::BOOKS, $exact->rowIds);
        self::assertNull($exact->nextCursor);
        self::assertNotNull($exact->lastCursor);
        self::assertNotNull($short->nextCursor);
    }

    /**
     * @return list<string>
     */
    private function expectedIds(string $listing, string $sort, Direction $direction): array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface);
        $entityManager->clear();

        if ('documents' === $listing) {
            $date = static fn (Document $document): \DateTimeImmutable => $document->documentDate ?? $document->depositedAt;
            $columns = match ($sort) {
                'date' => [
                    ['value' => $date, 'nulls' => Nulls::Last],
                    ['value' => static fn (Document $document): \DateTimeImmutable => $document->depositedAt, 'nulls' => Nulls::Last],
                ],
                'priority' => [['value' => static fn (Document $document): int => PriorityType::RANKS[$document->priority], 'nulls' => Nulls::Last]],
                default => [['value' => static fn (Document $document): string => $document->label, 'nulls' => Nulls::Last]],
            };

            return ReferenceOrder::ids($entityManager->getRepository(Document::class)->findAll(), $columns, static fn (Document $document): string => $document->id->toRfc4122(), $direction);
        }

        $title = ['value' => static fn (Book $book): string => $book->title, 'nulls' => Nulls::Last];
        $columns = match ($sort) {
            'title' => [$title],
            'author' => [['value' => static fn (Book $book): ?string => $book->author, 'nulls' => Nulls::Last], $title],
            'published' => [['value' => static fn (Book $book): ?\DateTimeImmutable => $book->publishedAt, 'nulls' => Nulls::Last]],
            'author-rating' => [
                ['value' => static fn (Book $book): ?string => $book->author, 'nulls' => Nulls::Last],
                ['value' => static fn (Book $book): ?int => $book->rating, 'nulls' => Nulls::First],
            ],
            default => [['value' => static fn (Book $book): ?int => $book->rating, 'nulls' => Nulls::First]],
        };

        return ReferenceOrder::ids($entityManager->getRepository(Book::class)->findAll(), $columns, static fn (Book $book): string => (string) $book->id, $direction);
    }

    private function executedCounts(): int
    {
        $queries = self::getContainer()->get('doctrine.debug_data_holder');
        \assert($queries instanceof DebugDataHolder);
        $executed = $queries->getData()['default'] ?? [];
        \assert(\is_array($executed));

        return \count(array_filter($executed, static fn (mixed $query): bool => \is_array($query) && \is_string($query['sql'] ?? null) && 1 === preg_match('/\bCOUNT\s*\(/i', $query['sql'])));
    }

    private function walker(): ListingWalker
    {
        $container = self::getContainer();
        $listings = $container->get('ogmdev_infinite_listing.registry');
        $paginator = $container->get('ogmdev_infinite_listing.paginator');
        $cursors = $container->get('ogmdev_infinite_listing.cursor_codec');
        \assert($listings instanceof ListingRegistry && $paginator instanceof KeysetPaginator && $cursors instanceof CursorCodec);

        return new ListingWalker($listings, $paginator, $cursors);
    }

    private static function fixtures(): DemoFixtures
    {
        $fixtures = self::getContainer()->get(DemoFixtures::class);
        \assert($fixtures instanceof DemoFixtures);

        return $fixtures;
    }
}
