<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Unit\DependencyInjection;

use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Attribute\AsInfiniteListing;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\DependencyInjection\Compiler\ListingPass;
use Ogmdev\InfiniteListingBundle\Listing\ListingRegistry;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;
use Ogmdev\InfiniteListingBundle\OgmdevInfiniteListingBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ListingPassTest extends TestCase
{
    private const array ENVIRONMENT = ['LISTING_BATCH_SIZE' => '40', 'LISTING_COUNT_TOTAL' => '1', 'LISTING_VIRTUALIZE' => '1'];

    public function testTaggedSourcesBecomeDefinitionsWithTheConfiguredDefaults(): void
    {
        $container = $this->container(PassBooks::class);

        $container->compile(true);

        $registry = $this->registry($container);
        $books = $registry->definition(PassBooks::class);
        self::assertSame('pass-books', $books->name);
        self::assertSame(10, $books->batchSize);
        self::assertSame(48, $books->estimatedRowHeight);
        self::assertTrue($books->virtualize);
        self::assertSame(['title', 'author'], array_keys($books->sortKeys));
        self::assertCount(2, $books->sortKeys['author']->columns);
        self::assertInstanceOf(PassBooks::class, $registry->source('pass-books'));
    }

    public function testRecordsOfSeveralRowsIgnoreTheVirtualizationOfTheBundle(): void
    {
        $container = $this->container(PassSeveralRows::class);

        $container->compile(true);

        self::assertFalse($this->registry($container)->definition(PassSeveralRows::class)->virtualize);
    }

    public function testSettingsReadFromTheEnvironmentReachTheDefinitions(): void
    {
        $bundle = new OgmdevInfiniteListingBundle();
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $container->setParameter('kernel.secret', 'secret');
        $container->setParameter('kernel.bundles', []);
        $container->setParameter('kernel.bundles_metadata', []);
        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);
        $container->registerExtension($extension);
        $container->loadFromExtension('ogmdev_infinite_listing', [
            'batch_size' => '%env(int:LISTING_BATCH_SIZE)%',
            'count_total' => '%env(bool:LISTING_COUNT_TOTAL)%',
            'virtualization' => ['enabled' => '%env(bool:LISTING_VIRTUALIZE)%'],
        ]);
        $bundle->build($container);
        $container->register(PassBooksTwin::class, PassBooksTwin::class)->addTag(OgmdevInfiniteListingBundle::SOURCE_TAG);
        $container->setAlias('test.registry', 'ogmdev_infinite_listing.registry')->setPublic(true);

        $_ENV = self::ENVIRONMENT + $_ENV;
        try {
            $container->compile(true);
            $registry = $container->get('test.registry');
        } finally {
            $_ENV = array_diff_key($_ENV, self::ENVIRONMENT);
        }

        self::assertInstanceOf(ListingRegistry::class, $registry);
        $books = $registry->definition('pass-books');
        self::assertSame(40, $books->batchSize);
        self::assertTrue($books->countTotal);
        self::assertTrue($books->virtualize);
    }

    /**
     * @return iterable<string, array{list<class-string>, string}>
     */
    public static function invalidSources(): iterable
    {
        yield 'two listings with one name' => [[PassBooks::class, PassBooksTwin::class], 'Two infinite listings are named "pass-books"'];
        yield 'a source without sort key' => [[PassWithoutSortKey::class], 'needs at least one #[SortKey]'];
        yield 'a default sort that is not a key' => [[PassUnknownDefaultSort::class], 'is not one of its sort keys'];
        yield 'a virtualized record of several rows' => [[PassVirtualizedSeveralRows::class], 'cannot virtualize records of several rows'];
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
        $container->compile(true);
    }

    private function container(string ...$classes): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter(OgmdevInfiniteListingBundle::DEFAULTS_PARAMETER, ['batchSize' => 25, 'untilMaxRows' => 500, 'countTotal' => true, 'virtualize' => true, 'overscan' => 8, 'estimatedRowHeight' => 48]);
        $container->register('ogmdev_infinite_listing.registry', ListingRegistry::class)->setArguments([[], [], new ServiceLocatorArgument([])])->setPublic(true);
        foreach ($classes as $class) {
            $container->register($class, $class)->addTag(OgmdevInfiniteListingBundle::SOURCE_TAG);
        }
        $container->addCompilerPass(new ListingPass());

        return $container;
    }

    private function registry(ContainerBuilder $container): ListingRegistry
    {
        $registry = $container->get('ogmdev_infinite_listing.registry');
        self::assertInstanceOf(ListingRegistry::class, $registry);

        return $registry;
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

#[AsInfiniteListing('pass-several-rows', defaultSort: 'title', singleRowRecords: false)]
#[SortKey('title', 'b.title')]
final readonly class PassSeveralRows implements ListingSource
{
    public function queryBuilder(?object $criteria): QueryBuilder
    {
        throw new \LogicException('Not queried.');
    }
}

#[AsInfiniteListing('pass-virtualized-several-rows', defaultSort: 'title', virtualize: true, singleRowRecords: false)]
#[SortKey('title', 'b.title')]
final readonly class PassVirtualizedSeveralRows implements ListingSource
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
