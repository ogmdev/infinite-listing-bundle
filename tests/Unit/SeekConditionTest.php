<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Unit;

use Ogmdev\InfiniteListingBundle\Keyset\ResolvedColumn;
use Ogmdev\InfiniteListingBundle\Keyset\SeekCondition;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SeekConditionTest extends TestCase
{
    /**
     * @return iterable<string, array{SeekCondition, non-empty-string}>
     */
    public static function leadingBounds(): iterable
    {
        $date = new ResolvedColumn('o.date', 'date_immutable', Nulls::Last, false);
        $category = new ResolvedColumn('o.category', 'string', Nulls::Last, true);
        $identifier = new ResolvedColumn('o.id', 'integer', Nulls::Last, false);

        yield 'after, ascending' => [SeekCondition::after([$date], $identifier, Direction::Asc, ['2026-11-21'], 7, 'a'), '(o.date >= :a0 AND '];
        yield 'after, descending' => [SeekCondition::after([$date], $identifier, Direction::Desc, ['2026-11-21'], 7, 'a'), '(o.date <= :a0 AND '];
        yield 'at or before, ascending' => [SeekCondition::atOrBefore([$date], $identifier, Direction::Asc, ['2026-11-21'], 7, 'u'), '(o.date <= :u0 AND '];
        yield 'after, NULLs still ahead' => [SeekCondition::after([$category, $date], $identifier, Direction::Asc, ['loisirs', '2026-11-21'], 7, 'a'), '((o.category >= :a0 OR o.category IS NULL) AND '];
        yield 'after, column of another table where rows compare' => [SeekCondition::after([$date], $identifier, Direction::Asc, ['2026-11-21'], 7, 'a', true), '(o.date >= :a0 AND '];
        yield 'after, cursor among the NULLs' => [SeekCondition::after([$category, $date], $identifier, Direction::Asc, [null, '2026-11-21'], 7, 'a'), '((o.category IS NULL AND '];
    }

    /**
     * @param non-empty-string $expectedStart
     */
    #[DataProvider('leadingBounds')]
    public function testTheLeadingColumnBoundsTheIndexScan(SeekCondition $condition, string $expectedStart): void
    {
        self::assertStringStartsWith($expectedStart, $condition->dql);
    }

    public function testARowComparisonStandsAlone(): void
    {
        $category = new ResolvedColumn('o.category', 'string', Nulls::Last, false, inListedTable: true);
        $label = new ResolvedColumn('o.label', 'string', Nulls::Last, false, inListedTable: true);
        $identifier = new ResolvedColumn('o.id', 'integer', Nulls::Last, false);

        $after = SeekCondition::after([$category, $label], $identifier, Direction::Asc, ['loisirs', 'Cinéma'], 7, 'a', true);
        $until = SeekCondition::atOrBefore([$category, $label], $identifier, Direction::Asc, ['loisirs', 'Cinéma'], 7, 'u', true);

        self::assertSame('INFINITE_LISTING_ROW(o.category, o.label, o.id) > INFINITE_LISTING_ROW(:a0, :a1, :a2)', $after->dql);
        self::assertSame('INFINITE_LISTING_ROW(o.category, o.label, o.id) <= INFINITE_LISTING_ROW(:u0, :u1, :u2)', $until->dql);
    }
}
