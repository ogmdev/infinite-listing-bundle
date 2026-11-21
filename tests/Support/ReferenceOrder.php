<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Support;

use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;

final readonly class ReferenceOrder
{
    /**
     * @template T of object
     *
     * @param list<T>                                                                             $rows
     * @param list<array{value: \Closure(T): (int|string|\DateTimeImmutable|null), nulls: Nulls}> $columns
     * @param \Closure(T): string                                                                 $id
     *
     * @return list<string>
     */
    public static function ids(array $rows, array $columns, \Closure $id, Direction $direction): array
    {
        $sign = Direction::Asc === $direction ? 1 : -1;
        usort($rows, static function (object $left, object $right) use ($columns, $id, $sign): int {
            foreach ($columns as $column) {
                $a = ($column['value'])($left);
                $b = ($column['value'])($right);
                if (null === $a && null === $b) {
                    continue;
                }
                if (null === $a || null === $b) {
                    return (null === $a) === (Nulls::Last === $column['nulls']) ? 1 : -1;
                }
                $comparison = $a <=> $b;
                if (0 !== $comparison) {
                    return $sign * $comparison;
                }
            }

            return $sign * strcmp(self::sortableId($id($left)), self::sortableId($id($right)));
        });

        return array_map($id, $rows);
    }

    private static function sortableId(string $id): string
    {
        return ctype_digit($id) ? str_pad($id, 20, '0', \STR_PAD_LEFT) : $id;
    }
}
