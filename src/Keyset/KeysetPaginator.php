<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Cursor\CursorPayload;
use Ogmdev\InfiniteListingBundle\Cursor\InvalidCursor;
use Ogmdev\InfiniteListingBundle\Listing\Batch;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingDefinition;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;
use Ogmdev\InfiniteListingBundle\Listing\RowsDecorator;

final readonly class KeysetPaginator
{
    private const string VALUE_ALIAS = 'il_k';
    private const string NULL_FLAG_ALIAS = 'il_n';
    private const string ID_ALIAS = 'il_id';

    public function __construct(
        private CursorCodec $cursors,
        private ColumnResolver $columns = new ColumnResolver(),
    ) {
    }

    public function fetch(ListingDefinition $definition, QueryBuilder $queryBuilder, Window $window, ?RowsDecorator $decorator = null, ?object $criteria = null): Batch
    {
        $sortKey = $definition->sortKeys[$window->sort] ?? throw new \InvalidArgumentException(\sprintf('The listing "%s" has no sort key "%s".', $definition->name, $window->sort));
        $connection = $queryBuilder->getEntityManager()->getConnection();
        $platform = $connection->getDatabasePlatform();
        $types = new DoctrineTypes($connection);
        $columns = array_map(
            static fn (ResolvedColumn $column): ResolvedColumn => $column->withBindingType($types->bindingType($column->type)),
            $this->columns->resolve($queryBuilder, $sortKey->columns),
        );
        $identifier = $this->columns->identifier($queryBuilder);
        $identifier = $identifier->withBindingType($types->bindingType($identifier->type));

        $limit = $window->until instanceof CursorPayload ? $definition->untilMaxRows : $definition->batchSize;
        $results = $this->read($queryBuilder, $columns, $identifier, $window, $limit, $platform);

        $more = \count($results) > $limit;
        $results = \array_slice($results, 0, $limit);

        $entities = [];
        $rowIds = [];
        $last = null;
        foreach ($results as $result) {
            if (!\is_array($result) || !\is_object($result[0] ?? null)) {
                throw new \LogicException(\sprintf('The query of the listing "%s" must select its root entity first.', $definition->name));
            }
            $entities[] = $result[0];
            $rowIds[] = $this->displayId($result[self::ID_ALIAS] ?? null);
            $last = $result;
        }

        $offset = $window->after->position ?? 0;
        $lastCursor = null;
        if (null !== $last) {
            $lastCursor = $this->cursors->encode(new CursorPayload(
                $definition->name,
                $window->sort,
                $window->direction,
                array_map(
                    static fn (int $index): int|float|string|bool|null => self::databaseValue($last[self::VALUE_ALIAS.$index] ?? null, $types->get($columns[$index]->type), $platform),
                    array_keys($columns),
                ),
                $this->identifierValue($last[self::ID_ALIAS] ?? null, $types->get($identifier->type), $platform),
                $offset + \count($entities),
            ));
        }

        $nextCursor = match (true) {
            $more => $lastCursor,
            $window->until instanceof CursorPayload => $lastCursor ?? $this->cursors->encode($window->until->withPosition($offset)),
            default => null,
        };
        $reachesTheEnd = !$more && !$window->until instanceof CursorPayload;
        $total = match (true) {
            $reachesTheEnd => $offset + \count($entities),
            $window->withTotal => $this->count(clone $queryBuilder),
            default => null,
        };
        $rows = $decorator?->decorate($entities, $criteria) ?? $entities;

        return new Batch($rows, $rowIds, $offset, $nextCursor, $lastCursor, $total);
    }

    /**
     * @param non-empty-list<ResolvedColumn> $columns
     *
     * @return list<mixed>
     */
    private function read(QueryBuilder $queryBuilder, array $columns, ResolvedColumn $identifier, Window $window, int $limit, AbstractPlatform $platform): array
    {
        foreach ([$window->after, $window->until] as $cursor) {
            if ($cursor instanceof CursorPayload && \count($cursor->values) !== \count($columns)) {
                throw InvalidCursor::shapeMismatch();
            }
        }

        $asRow = RowFunction::seeksIndex($queryBuilder->getEntityManager());
        $segments = Segment::of($columns);
        $first = $window->after instanceof CursorPayload ? $this->segmentHolding($segments, $window->after) : 0;
        $last = $window->until instanceof CursorPayload ? $this->segmentHolding($segments, $window->until) : \count($segments) - 1;

        $results = [];
        for ($position = $first; $position <= $last && \count($results) <= $limit; ++$position) {
            $segment = $segments[$position];
            $query = clone $queryBuilder;
            $query->resetDQLPart('orderBy');
            if (null !== $segment->condition) {
                $query->andWhere($segment->condition);
            }
            $this->order($query, $columns, $segment, $identifier, $window->direction, $platform);

            if ($position === $first && $window->after instanceof CursorPayload) {
                $this->restrict($query, SeekCondition::after($segment->ordered, $identifier, $window->direction, $segment->seekValues($window->after), $window->after->id, 'il_a', $asRow));
            }
            if ($position === $last && $window->until instanceof CursorPayload) {
                $this->restrict($query, SeekCondition::atOrBefore($segment->ordered, $identifier, $window->direction, $segment->seekValues($window->until), $window->until->id, 'il_u', $asRow));
            }

            $rows = $query->setFirstResult(0)->setMaxResults($limit + 1 - \count($results))->getQuery()->getResult();
            if (!\is_array($rows)) {
                throw new \LogicException('The listing query must return a list.');
            }
            array_push($results, ...array_values($rows));
        }

        return $results;
    }

    /**
     * @param non-empty-list<Segment> $segments
     */
    private function segmentHolding(array $segments, CursorPayload $cursor): int
    {
        foreach ($segments as $position => $segment) {
            if ($segment->holds($cursor)) {
                return $position;
            }
        }

        throw InvalidCursor::shapeMismatch();
    }

    /**
     * @param list<ResolvedColumn> $columns
     */
    private function order(QueryBuilder $query, array $columns, Segment $segment, ResolvedColumn $identifier, Direction $direction, AbstractPlatform $platform): void
    {
        $native = NullOrdering::nativePlacement($platform, $direction);

        foreach ($columns as $index => $column) {
            $query->addSelect(\sprintf('%s AS %s', $column->expression, self::VALUE_ALIAS.$index));
            $ordered = $segment->ordered[$index - $segment->skipped] ?? null;
            if (null === $ordered) {
                continue;
            }
            if ($ordered->nullable && $ordered->nulls !== $native) {
                $flag = self::NULL_FLAG_ALIAS.$index;
                $query->addSelect(\sprintf('CASE WHEN %s IS NULL THEN 1 ELSE 0 END AS HIDDEN %s', $ordered->expression, $flag));
                $query->addOrderBy($flag, SortOrder::of(Nulls::Last === $ordered->nulls ? Direction::Asc : Direction::Desc));
            }
            $query->addOrderBy(self::VALUE_ALIAS.$index, SortOrder::of($direction));
        }

        $query->addSelect(\sprintf('%s AS %s', $identifier->expression, self::ID_ALIAS));
        $query->addOrderBy($identifier->expression, SortOrder::of($direction));
    }

    private function restrict(QueryBuilder $query, SeekCondition $condition): void
    {
        $query->andWhere($condition->dql);
        foreach ($condition->parameters as $name => $parameter) {
            $query->setParameter($name, $parameter['value'], $parameter['type']);
        }
    }

    private function count(QueryBuilder $query): int
    {
        $query->resetDQLPart('orderBy')->setFirstResult(0)->setMaxResults(null);

        return \count(new Paginator($query->getQuery(), false));
    }

    private static function databaseValue(mixed $value, ?Type $type, AbstractPlatform $platform): int|float|string|bool|null
    {
        if (null === $value || \is_scalar($value)) {
            return $value;
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($type instanceof Type) {
            $converted = $type->convertToDatabaseValue($value, $platform);
            if (null === $converted || \is_scalar($converted)) {
                return $converted;
            }
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        throw new \LogicException(\sprintf('A sort value of type "%s" needs the Doctrine type of its column: declare it with new Column(type: ...).', get_debug_type($value)));
    }

    private function identifierValue(mixed $value, ?Type $type, AbstractPlatform $platform): int|string
    {
        $converted = self::databaseValue($value, $type, $platform);
        if (\is_int($converted) || \is_string($converted)) {
            return $converted;
        }

        throw new \LogicException(\sprintf('The identifier of a listing row must convert to an integer or a string, got "%s".', get_debug_type($converted)));
    }

    private function displayId(mixed $value): string
    {
        if (\is_int($value) || \is_string($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        throw new \LogicException(\sprintf('The identifier of a listing row must be an integer, a string or a Stringable, got "%s".', get_debug_type($value)));
    }
}
