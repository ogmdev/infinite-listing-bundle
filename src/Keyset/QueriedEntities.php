<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\AST\PartialObjectExpression;
use Doctrine\ORM\Query\AST\SelectExpression;
use Doctrine\ORM\Query\AST\SelectStatement;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;

/**
 * @internal
 */
final readonly class QueriedEntities
{
    /**
     * @param array<string, ClassMetadata<object>> $metadata
     * @param list<string>                         $outerJoined
     * @param list<string>                         $wholeCollections
     */
    private function __construct(
        private QueryBuilder $queryBuilder,
        private array $metadata,
        private array $outerJoined,
        private array $wholeCollections,
    ) {
    }

    public static function of(QueryBuilder $queryBuilder): self
    {
        $entityManager = $queryBuilder->getEntityManager();
        $metadata = [];
        foreach ($queryBuilder->getRootAliases() as $index => $alias) {
            $metadata[$alias] = $entityManager->getClassMetadata($queryBuilder->getRootEntities()[$index]);
        }

        $outerJoined = [];
        $wholeCollections = [];
        /** @var array<string, list<Join>> $joins */
        $joins = $queryBuilder->getDQLPart('join');
        foreach (array_merge(...array_values($joins)) as $join) {
            $alias = $join->getAlias();
            if (null === $alias) {
                continue;
            }
            if (Join::LEFT_JOIN === $join->getJoinType()) {
                $outerJoined[] = $alias;
            }
            if (1 !== preg_match('/^([A-Za-z_]\w*)\.([A-Za-z_]\w*)$/', $join->getJoin(), $path)) {
                if (class_exists($join->getJoin())) {
                    $metadata[$alias] = $entityManager->getClassMetadata($join->getJoin());
                }

                continue;
            }
            $owner = $metadata[$path[1]] ?? null;
            if (!$owner instanceof ClassMetadata || !$owner->hasAssociation($path[2])) {
                continue;
            }
            $metadata[$alias] = $entityManager->getClassMetadata($owner->getAssociationTargetClass($path[2]));
            if ($owner->isCollectionValuedAssociation($path[2]) && null === $join->getCondition()) {
                $wholeCollections[] = $alias;
            }
        }

        return new self($queryBuilder, $metadata, $outerJoined, $wholeCollections);
    }

    /**
     * @return ClassMetadata<object>|null
     */
    public function metadataOf(string $alias): ?ClassMetadata
    {
        return $this->metadata[$alias] ?? null;
    }

    public function isOuterJoined(string $alias): bool
    {
        return \in_array($alias, $this->outerJoined, true);
    }

    public function assertNoWholeCollectionIsFetched(): void
    {
        $fetched = [] === $this->wholeCollections ? [] : array_intersect($this->wholeCollections, $this->selectedAliases());
        if ([] !== $fetched) {
            throw new \LogicException(\sprintf('The listing query selects the joined collection "%s": a batch counts SQL rows, so entities would be lost. Remove it from the select and load it from the entities of the batch, or join it WITH a condition that keeps one row per entity.', implode('", "', $fetched)));
        }
    }

    /**
     * @return list<string>
     */
    private function selectedAliases(): array
    {
        $statement = $this->queryBuilder->getQuery()->getAST();
        if (!$statement instanceof SelectStatement) {
            return [];
        }

        $aliases = [];
        foreach ($statement->selectClause->selectExpressions as $selected) {
            $expression = $selected instanceof SelectExpression ? $selected->expression : null;
            if ($expression instanceof PartialObjectExpression) {
                $expression = $expression->identificationVariable;
            }
            if (\is_string($expression)) {
                $aliases[] = $expression;
            }
        }

        return $aliases;
    }
}
