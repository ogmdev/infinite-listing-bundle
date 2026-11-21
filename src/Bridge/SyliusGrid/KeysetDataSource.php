<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Bridge\SyliusGrid;

use Doctrine\ORM\Query\Expr\OrderBy;
use Doctrine\ORM\QueryBuilder;
use Ogmdev\InfiniteListingBundle\Attribute\Column;
use Ogmdev\InfiniteListingBundle\Attribute\SortKey;
use Ogmdev\InfiniteListingBundle\Cursor\CursorCodec;
use Ogmdev\InfiniteListingBundle\Cursor\CursorPayload;
use Ogmdev\InfiniteListingBundle\Cursor\InvalidCursor;
use Ogmdev\InfiniteListingBundle\Http\FragmentRequest;
use Ogmdev\InfiniteListingBundle\Http\ListingRequest;
use Ogmdev\InfiniteListingBundle\Keyset\KeysetPaginator;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingDefinition;
use Ogmdev\InfiniteListingBundle\Twig\ListingView;
use Sylius\Bundle\GridBundle\Doctrine\DataSourceInterface;
use Sylius\Component\Grid\Data\ExpressionBuilderInterface;
use Sylius\Component\Grid\Parameters;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final readonly class KeysetDataSource implements DataSourceInterface
{
    private const string CURSOR_PARAMETER = 'cursor';
    private const string UNTIL_PARAMETER = 'until';

    /**
     * @param array{batchSize: int, untilMaxRows: int, countTotal: bool, virtualize: bool, overscan: int, estimatedRowHeight: int} $settings
     */
    public function __construct(
        private DataSourceInterface $dataSource,
        private KeysetPaginator $paginator,
        private CursorCodec $cursors,
        private RequestStack $requests,
        private string $listing,
        private array $settings,
    ) {
    }

    public function restrict($expression, string $condition = self::CONDITION_AND): void
    {
        $this->dataSource->restrict($expression, $condition);
    }

    public function getExpressionBuilder(): ExpressionBuilderInterface
    {
        return $this->dataSource->getExpressionBuilder();
    }

    public function getQueryBuilder(): QueryBuilder
    {
        $queryBuilder = $this->dataSource->getQueryBuilder();
        if (!$queryBuilder instanceof QueryBuilder) {
            throw new \LogicException('The keyset grid driver needs a Doctrine ORM query builder.');
        }

        return $queryBuilder;
    }

    public function getData(Parameters $parameters): ListingView
    {
        $queryBuilder = $this->getQueryBuilder();
        [$columns, $direction] = $this->ordering($queryBuilder);
        $sort = implode(',', array_map(static fn (Column $column): string => $column->expression, $columns));

        $definition = new ListingDefinition(
            $this->listing,
            self::class,
            [$sort => new SortKey($sort, $columns)],
            $sort,
            $direction,
            $this->settings['batchSize'],
            $this->settings['untilMaxRows'],
            $this->settings['countTotal'],
            $this->settings['virtualize'],
            $this->settings['overscan'],
            $this->settings['estimatedRowHeight'],
            true,
            ['sort' => '', 'direction' => '', 'cursor' => self::CURSOR_PARAMETER, 'until' => self::UNTIL_PARAMETER],
        );

        $request = $this->requests->getCurrentRequest();
        $listingRequest = new ListingRequest(
            $definition,
            new GridQuerySource($queryBuilder),
            $sort,
            $direction,
            $this->cursor($parameters, self::CURSOR_PARAMETER, $sort, $direction),
            $this->cursor($parameters, self::UNTIL_PARAMETER, $sort, $direction),
            $request instanceof Request && FragmentRequest::targetsFrame($request, $definition->pagerId()),
            $request instanceof Request ? $request->getBaseUrl().$request->getPathInfo() : '',
            $parameters->all(),
        );

        try {
            $batch = $this->paginator->fetch($definition, $queryBuilder, $listingRequest->window());
        } catch (InvalidCursor $invalid) {
            throw new UnprocessableEntityHttpException($invalid->getMessage(), $invalid);
        }

        $criteria = $parameters->get('criteria', []);

        return new ListingView($listingRequest, $batch, \is_array($criteria) && [] !== array_filter($criteria, self::isActiveCriterion(...)));
    }

    /**
     * @return array{non-empty-list<Column>, Direction}
     */
    private function ordering(QueryBuilder $queryBuilder): array
    {
        $columns = [];
        $directions = [];
        /** @var list<OrderBy> $orderBy */
        $orderBy = $queryBuilder->getDQLPart('orderBy');
        foreach ($orderBy as $clause) {
            foreach ($clause->getParts() as $part) {
                $position = strrpos($part, ' ');
                $direction = false === $position ? null : Direction::tryFrom(strtolower(substr($part, $position + 1)));
                if (false === $position || null === $direction) {
                    $columns[] = new Column($part);
                    $directions[] = Direction::Asc;
                    continue;
                }
                $columns[] = new Column(substr($part, 0, $position));
                $directions[] = $direction;
            }
        }

        if ([] === $columns) {
            $metadata = $queryBuilder->getEntityManager()->getClassMetadata($queryBuilder->getRootEntities()[0]);

            return [[new Column($queryBuilder->getRootAliases()[0].'.'.$metadata->getSingleIdentifierFieldName(), nullable: false)], Direction::Asc];
        }

        if (\count(array_unique(array_map(static fn (Direction $direction): string => $direction->value, $directions))) > 1) {
            throw new \LogicException('A keyset grid sorts every field in one direction.');
        }

        return [$columns, $directions[0]];
    }

    private function cursor(Parameters $parameters, string $name, string $sort, Direction $direction): ?CursorPayload
    {
        $cursor = $parameters->get($name);
        if (!\is_string($cursor) || '' === $cursor) {
            return null;
        }

        try {
            return $this->cursors->decode($cursor, $this->listing, $sort, $direction);
        } catch (InvalidCursor $invalid) {
            throw new UnprocessableEntityHttpException($invalid->getMessage(), $invalid);
        }
    }

    private static function isActiveCriterion(mixed $criterion): bool
    {
        if (\is_array($criterion) && \array_key_exists('value', $criterion)) {
            return self::isActiveCriterion($criterion['value']);
        }
        if (\is_array($criterion)) {
            return [] !== array_filter($criterion, self::isActiveCriterion(...));
        }

        return null !== $criterion && '' !== $criterion && false !== $criterion;
    }
}
