<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Unit;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Ogmdev\InfiniteListingBundle\Keyset\NullOrdering;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NullOrderingTest extends TestCase
{
    /**
     * @return iterable<string, array{AbstractPlatform, Direction, Nulls}>
     */
    public static function placements(): iterable
    {
        yield 'PostgreSQL ascending' => [new PostgreSQLPlatform(), Direction::Asc, Nulls::Last];
        yield 'PostgreSQL descending' => [new PostgreSQLPlatform(), Direction::Desc, Nulls::First];
        yield 'MySQL ascending' => [new MySQL80Platform(), Direction::Asc, Nulls::First];
        yield 'MySQL descending' => [new MySQL80Platform(), Direction::Desc, Nulls::Last];
        yield 'MariaDB ascending' => [new MariaDBPlatform(), Direction::Asc, Nulls::First];
        yield 'SQLite ascending' => [new SQLitePlatform(), Direction::Asc, Nulls::First];
        yield 'SQLite descending' => [new SQLitePlatform(), Direction::Desc, Nulls::Last];
    }

    #[DataProvider('placements')]
    public function testTheNativePlacementOfNullsIsKnownPerPlatform(AbstractPlatform $platform, Direction $direction, Nulls $expected): void
    {
        self::assertSame($expected, NullOrdering::nativePlacement($platform, $direction));
    }
}
