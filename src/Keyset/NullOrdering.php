<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\DB2Platform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;

/**
 * @internal
 */
final readonly class NullOrdering
{
    public static function nativePlacement(AbstractPlatform $platform, Direction $direction): ?Nulls
    {
        $nullsSortHigh = match (true) {
            $platform instanceof PostgreSQLPlatform, $platform instanceof OraclePlatform, $platform instanceof DB2Platform => true,
            $platform instanceof AbstractMySQLPlatform, $platform instanceof SQLitePlatform, $platform instanceof SQLServerPlatform => false,
            default => null,
        };

        if (null === $nullsSortHigh) {
            return null;
        }

        return $nullsSortHigh === (Direction::Asc === $direction) ? Nulls::Last : Nulls::First;
    }
}
