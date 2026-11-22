<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;
use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Book;
use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Document;
use Ogmdev\InfiniteListingBundle\Tests\Application\Fixtures\DemoFixtures;
use Ogmdev\InfiniteListingBundle\Tests\Support\ListingWalker;
use Ogmdev\InfiniteListingBundle\Tests\Support\ReferenceOrder;
use PHPUnit\Framework\Attributes\DataProvider;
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
        foreach (['date', 'label'] as $sort) {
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

    public function testTheTotalIsCountedOnlyWhenAsked(): void
    {
        $walker = $this->walker();
        $definition = $walker->definition('books');

        self::assertSame(DemoFixtures::BOOKS, $walker->batch($definition, 'title', Direction::Asc, withTotal: true)->total);
        self::assertNull($walker->batch($definition, 'title', Direction::Asc)->total);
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

    private function walker(): ListingWalker
    {
        $container = self::getContainer();
        $listings = $container->get(ListingRegistry::class);
        $paginator = $container->get(KeysetPaginator::class);
        $cursors = $container->get(CursorCodec::class);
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
