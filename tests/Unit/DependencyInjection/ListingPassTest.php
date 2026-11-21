<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Unit\DependencyInjection;

use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Attribute\AsInfiniteListing;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler\ListingPass;
use Ogmdev\InfiniteListingBundle\InfiniteListingBundle;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

final class ListingPassTest extends TestCase
{
    public function testTaggedSourcesBecomeDefinitionsWithTheConfiguredDefaults(): void
    {
        $container = $this->container(PassBooks::class);

        new ListingPass()->process($container);

        $registry = $container->getDefinition(ListingRegistry::class);
        $definitions = $registry->getArgument(0);
        self::assertIsArray($definitions);
        self::assertSame(['pass-books'], array_keys($definitions));
        $books = $definitions['pass-books'];
        self::assertIsArray($books);
        self::assertSame(10, $books['batchSize']);
        self::assertSame(48, $books['estimatedRowHeight']);
        self::assertTrue($books['virtualize']);
        self::assertIsArray($books['sortKeys']);
        self::assertSame(['title', 'author'], array_keys($books['sortKeys']));
        self::assertSame([PassBooks::class => 'pass-books'], $registry->getArgument(1));
        self::assertInstanceOf(Reference::class, $registry->getArgument(2));
    }

    /**
     * @return iterable<string, array{list<class-string>, string}>
     */
    public static function invalidSources(): iterable
    {
        yield 'two listings with one name' => [[PassBooks::class, PassBooksTwin::class], 'Two infinite listings are named "pass-books"'];
        yield 'a source without sort key' => [[PassWithoutSortKey::class], 'needs at least one #[SortKey]'];
        yield 'a default sort that is not a key' => [[PassUnknownDefaultSort::class], 'is not one of its sort keys'];
        yield 'a class that is not a source' => [[PassNotASource::class], 'must implement'];
    }

    /**
     * @param list<class-string> $classes
     */
    #[DataProvider('invalidSources')]
    public function testAnInvalidListingFailsTheContainerCompilation(array $classes, string $message): void
    {
        $container = $this->container(...$classes);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);
        new ListingPass()->process($container);
    }

    private function container(string ...$classes): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('infinite_listing.defaults', ['batchSize' => 25, 'untilMaxRows' => 500, 'countTotal' => true, 'virtualize' => true, 'overscan' => 8, 'estimatedRowHeight' => 48]);
        $container->register(ListingRegistry::class)->setArguments([[], [], new ServiceLocatorArgument([])]);
        foreach ($classes as $class) {
            $container->register($class, $class)->addTag(InfiniteListingBundle::SOURCE_TAG);
        }

        return $container;
    }
}

#[AsInfiniteListing('pass-books', defaultSort: 'title', batchSize: 10)]
#[SortKey('title', 'b.title')]
#[SortKey('author', ['b.author', 'b.title'])]
final readonly class PassBooks implements ListingSource
{
    public function queryBuilder(?object $criteria): QueryBuilder
    {
        throw new \LogicException('Not queried.');
    }
}

#[AsInfiniteListing('pass-books', defaultSort: 'title')]
#[SortKey('title', 'b.title')]
final readonly class PassBooksTwin implements ListingSource
{
    public function queryBuilder(?object $criteria): QueryBuilder
    {
        throw new \LogicException('Not queried.');
    }
}

#[AsInfiniteListing('pass-empty', defaultSort: 'title')]
final readonly class PassWithoutSortKey implements ListingSource
{
    public function queryBuilder(?object $criteria): QueryBuilder
    {
        throw new \LogicException('Not queried.');
    }
}

#[AsInfiniteListing('pass-unknown', defaultSort: 'rating')]
#[SortKey('title', 'b.title')]
final readonly class PassUnknownDefaultSort implements ListingSource
{
    public function queryBuilder(?object $criteria): QueryBuilder
    {
        throw new \LogicException('Not queried.');
    }
}

#[AsInfiniteListing('pass-plain', defaultSort: 'title')]
#[SortKey('title', 'b.title')]
final readonly class PassNotASource
{
}
