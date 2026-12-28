<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Attribute\Column;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;

/**
 * @internal
 */
final readonly class ColumnResolver
{
    private const string SMALLFLOAT_SINCE_DBAL_4_1 = 'smallfloat';
    private const string PATH = '/^\s*([A-Za-z_]\w*)\.([A-Za-z_][\w.]*)\s*$/';

    /**
     * @param non-empty-list<Column> $columns
     *
     * @return non-empty-list<ResolvedColumn>
     */
    public function resolve(QueryBuilder $queryBuilder, array $columns): array
    {
        $entities = QueriedEntities::of($queryBuilder);
        $entities->assertNoWholeCollectionIsFetched();
        $platform = $queryBuilder->getEntityManager()->getConnection()->getDatabasePlatform();

        return array_map(function (Column $column) use ($queryBuilder, $entities, $platform): ResolvedColumn {
            $mapping = $this->mappedField($queryBuilder, $entities, $column->expression);
            $type = $mapping['type'] ?? $column->type;
            $this->assertReadsBackExactly($column->expression, $type, $platform);

            return new ResolvedColumn(
                trim($column->expression),
                $type,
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
     * @return array{type: ?string, nullable: bool, inListedTable: bool}|null
     */
    private function mappedField(QueryBuilder $queryBuilder, QueriedEntities $entities, string $expression): ?array
    {
        if (1 !== preg_match(self::PATH, $expression, $matches)) {
            return null;
        }
        $metadata = $entities->metadataOf($matches[1]);
        if (!$metadata instanceof ClassMetadata || !$metadata->hasField($matches[2])) {
            return null;
        }

        return [
            'type' => $metadata->getTypeOfField($matches[2]),
            'nullable' => $entities->isOuterJoined($matches[1]) || $metadata->isNullable($matches[2]),
            'inListedTable' => $matches[1] === ($queryBuilder->getRootAliases()[0] ?? null) && !$metadata->isInheritanceTypeJoined(),
        ];
    }

    private function assertReadsBackExactly(string $expression, ?string $type, AbstractPlatform $platform): void
    {
        if (self::SMALLFLOAT_SINCE_DBAL_4_1 === $type && $platform instanceof AbstractMySQLPlatform) {
            throw new \LogicException(\sprintf('The sort column "%s" is a "%s", which MySQL and MariaDB read back rounded: the next batch would start over. Map it as "%s" or "%s".', trim($expression), $type, Types::FLOAT, Types::DECIMAL));
        }
    }
}
