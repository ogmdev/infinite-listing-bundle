<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Listing\Direction;

/**
 * @internal
 */
final class SortOrder
{
    private static ?bool $acceptsEnum = null;

    public static function of(Direction $direction): \SortDirection|string
    {
        if (self::acceptsEnum()) {
            return Direction::Asc === $direction ? \SortDirection::Ascending : \SortDirection::Descending;
        }

        return strtoupper($direction->value);
    }

    private static function acceptsEnum(): bool
    {
        if (null !== self::$acceptsEnum) {
            return self::$acceptsEnum;
        }

        $type = new \ReflectionMethod(QueryBuilder::class, 'addOrderBy')->getParameters()[1]->getType();
        $names = $type instanceof \ReflectionUnionType
            ? array_map(static fn (\ReflectionType $member): string => $member instanceof \ReflectionNamedType ? $member->getName() : '', $type->getTypes())
            : [];

        return self::$acceptsEnum = enum_exists(\SortDirection::class) && \in_array(\SortDirection::class, $names, true);
    }
}
