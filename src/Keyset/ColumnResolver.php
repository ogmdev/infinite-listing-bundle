<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Attribute\Column;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;

/**
 * @internal
 */
final readonly class ColumnResolver
{
    private const string PATH = '/^\s*([A-Za-z_]\w*)\.([A-Za-z_][\w.]*)\s*$/';

    /**
     * @param non-empty-list<Column> $columns
     *
     * @return non-empty-list<ResolvedColumn>
     */
    public function resolve(QueryBuilder $queryBuilder, array $columns): array
    {
        $classes = $this->classesByAlias($queryBuilder);

        return array_map(function (Column $column) use ($queryBuilder, $classes): ResolvedColumn {
            $mapping = $this->mappedField($queryBuilder, $classes, $column->expression);

            return new ResolvedColumn(
                trim($column->expression),
                $mapping['type'] ?? $column->type,
                $column->nulls,
                $column->nullable ?? $mapping['nullable'] ?? true,
                inListedTable: $mapping['inListedTable'] ?? false,
                mappedField: null !== $mapping,
            );
        }, $columns);
    }

    public function identifier(QueryBuilder $queryBuilder): ResolvedColumn
    {
        $alias = $queryBuilder->getRootAliases()[0] ?? throw new \LogicException('The listing query has no root alias.');
        $metadata = $queryBuilder->getEntityManager()->getClassMetadata($queryBuilder->getRootEntities()[0]);
        if (1 !== \count($metadata->getIdentifierFieldNames())) {
            throw new \LogicException(\sprintf('The keyset breaks ties on the identifier of "%s", which must be a single column.', $metadata->getName()));
        }
        $field = $metadata->getSingleIdentifierFieldName();

        return new ResolvedColumn($alias.'.'.$field, $metadata->getTypeOfField($field), Nulls::Last, false, mappedField: true);
    }

    /**
     * @return array<string, ClassMetadata<object>>
     */
    private function classesByAlias(QueryBuilder $queryBuilder): array
    {
        $entityManager = $queryBuilder->getEntityManager();
        $classes = [];
        foreach ($queryBuilder->getRootAliases() as $index => $alias) {
            $classes[$alias] = $entityManager->getClassMetadata($queryBuilder->getRootEntities()[$index]);
        }

        /** @var array<string, list<Join>> $joins */
        $joins = $queryBuilder->getDQLPart('join');
        foreach ($joins as $rootJoins) {
            foreach ($rootJoins as $join) {
                $alias = $join->getAlias();
                if (null === $alias) {
                    continue;
                }
                $target = $this->joinTarget($classes, $join->getJoin());
                if (null !== $target) {
                    $classes[$alias] = $entityManager->getClassMetadata($target);
                }
            }
        }

        return $classes;
    }

    /**
     * @param array<string, ClassMetadata<object>> $classes
     *
     * @return class-string|null
     */
    private function joinTarget(array $classes, string $join): ?string
    {
        if (1 === preg_match('/^([A-Za-z_]\w*)\.([A-Za-z_]\w*)$/', $join, $matches)) {
            $owner = $classes[$matches[1]] ?? null;

            return null !== $owner && $owner->hasAssociation($matches[2]) ? $owner->getAssociationTargetClass($matches[2]) : null;
        }

        return class_exists($join) ? $join : null;
    }

    /**
     * @param array<string, ClassMetadata<object>> $classes
     *
     * @return array{type: ?string, nullable: bool, inListedTable: bool}|null
     */
    private function mappedField(QueryBuilder $queryBuilder, array $classes, string $expression): ?array
    {
        if (1 !== preg_match(self::PATH, $expression, $matches)) {
            return null;
        }
        $metadata = $classes[$matches[1]] ?? null;
        if (null === $metadata || !$metadata->hasField($matches[2])) {
            return null;
        }

        $joinedThroughOuterJoin = $this->isOuterJoined($queryBuilder, $matches[1]);

        return [
            'type' => $metadata->getTypeOfField($matches[2]),
            'nullable' => $joinedThroughOuterJoin || $metadata->isNullable($matches[2]),
            'inListedTable' => $matches[1] === ($queryBuilder->getRootAliases()[0] ?? null) && !$metadata->isInheritanceTypeJoined(),
        ];
    }

    private function isOuterJoined(QueryBuilder $queryBuilder, string $alias): bool
    {
        /** @var array<string, list<Join>> $joins */
        $joins = $queryBuilder->getDQLPart('join');
        foreach ($joins as $rootJoins) {
            foreach ($rootJoins as $join) {
                if ($join->getAlias() === $alias) {
                    return Join::LEFT_JOIN === $join->getJoinType();
                }
            }
        }

        return false;
    }
}
