<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Unit;

use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListingDefinitionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function invalidDefinitions(): iterable
    {
        yield 'a name that is not an HTML id prefix' => ['Books list', 'title', 25];
        yield 'a default sort that is not a sort key' => ['books', 'rating', 25];
        yield 'an empty batch' => ['books', 'title', 0];
    }

    #[DataProvider('invalidDefinitions')]
    public function testAnInvalidDefinitionIsRefused(string $name, string $defaultSort, int $batchSize): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->definition($name, $defaultSort, $batchSize);
    }

    public function testAnUnknownSortOrDirectionFallsBackToTheDefaults(): void
    {
        $definition = $this->definition('books', 'title', 25);

        self::assertSame('title', $definition->sortOrDefault('unknown'));
        self::assertSame('published', $definition->sortOrDefault('published'));
        self::assertSame(Direction::Desc, $definition->directionOrDefault('published', 'sideways'));
        self::assertSame(Direction::Asc, $definition->directionOrDefault('published', 'asc'));
        self::assertSame(Direction::Asc, $definition->directionOrDefault('title', null));
    }

    private function definition(string $name, string $defaultSort, int $batchSize): ListingDefinition
    {
        return new ListingDefinition(
            $name,
            'source',
            ['title' => new SortKey('title', 'b.title'), 'published' => new SortKey('published', 'b.publishedAt', Direction::Desc)],
            $defaultSort,
            Direction::Asc,
            $batchSize,
            500,
            true,
            false,
            8,
            48,
            true,
            ['sort' => 'sort', 'direction' => 'direction', 'cursor' => 'cursor', 'until' => 'until'],
        );
    }
}
