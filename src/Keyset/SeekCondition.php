<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Doctrine\DBAL\ParameterType;
use Ogmdev\InfiniteListingBundle\Cursor\InvalidCursor;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;

/**
 * @internal
 */
final readonly class SeekCondition
{
    /**
     * @param array<string, array{value: int|float|string|bool, type: ParameterType}> $parameters
     */
    private function __construct(
        public string $dql,
        public array $parameters,
    ) {
    }

    /**
     * @param list<ResolvedColumn>             $columns
     * @param list<int|float|string|bool|null> $values
     */
    public static function after(array $columns, ResolvedColumn $identifier, Direction $direction, array $values, int|string $id, string $parameterPrefix): self
    {
        return self::build($columns, $identifier, $direction, $values, $id, $parameterPrefix, true);
    }

    /**
     * @param list<ResolvedColumn>             $columns
     * @param list<int|float|string|bool|null> $values
     */
    public static function atOrBefore(array $columns, ResolvedColumn $identifier, Direction $direction, array $values, int|string $id, string $parameterPrefix): self
    {
        return self::build($columns, $identifier, $direction, $values, $id, $parameterPrefix, false);
    }

    /**
     * @param list<ResolvedColumn>             $columns
     * @param list<int|float|string|bool|null> $values
     */
    private static function build(array $columns, ResolvedColumn $identifier, Direction $direction, array $values, int|string $id, string $parameterPrefix, bool $after): self
    {
        if (\count($values) !== \count($columns)) {
            throw InvalidCursor::shapeMismatch();
        }

        $operator = $after === (Direction::Asc === $direction) ? '>' : '<';
        $parameters = [];
        $idParameter = $parameterPrefix.'id';
        $parameters[$idParameter] = ['value' => $id, 'type' => $identifier->bindingType ?? self::parameterType($id)];
        $condition = \sprintf('%s %s%s :%s', $identifier->expression, $operator, $after ? '' : '=', $idParameter);

        for ($index = \count($columns) - 1; $index >= 0; --$index) {
            $column = $columns[$index];
            $value = $values[$index];
            $expression = $column->expression;
            $strictly = [];

            if (null === $value) {
                if (!$column->nullable) {
                    throw InvalidCursor::shapeMismatch();
                }
                if ($column->nulls === ($after ? Nulls::First : Nulls::Last)) {
                    $strictly[] = \sprintf('%s IS NOT NULL', $expression);
                }
                $equal = \sprintf('%s IS NULL', $expression);
            } else {
                $parameter = $parameterPrefix.$index;
                $parameters[$parameter] = ['value' => $value, 'type' => $column->bindingType ?? self::parameterType($value)];
                $strictly[] = \sprintf('%s %s :%s', $expression, $operator, $parameter);
                if ($column->nullable && $column->nulls === ($after ? Nulls::Last : Nulls::First)) {
                    $strictly[] = \sprintf('%s IS NULL', $expression);
                }
                $equal = \sprintf('%s = :%s', $expression, $parameter);
            }

            $strictly[] = \sprintf('(%s AND %s)', $equal, $condition);
            $condition = '('.implode(' OR ', $strictly).')';
        }

        $bound = [] === $columns ? null : self::leadingBound($columns[0], $values[0], $operator, $parameterPrefix.'0', $after);
        if (null !== $bound) {
            $condition = \sprintf('(%s AND %s)', $bound, $condition);
        }

        return new self($condition, $parameters);
    }

    private static function leadingBound(ResolvedColumn $column, int|float|string|bool|null $value, string $operator, string $parameter, bool $after): ?string
    {
        if (null === $value) {
            return null;
        }

        $bound = \sprintf('%s %s= :%s', $column->expression, $operator, $parameter);

        return $column->nullable && $column->nulls === ($after ? Nulls::Last : Nulls::First)
            ? \sprintf('(%s OR %s IS NULL)', $bound, $column->expression)
            : $bound;
    }

    private static function parameterType(int|float|string|bool $value): ParameterType
    {
        return match (true) {
            \is_int($value) => ParameterType::INTEGER,
            \is_bool($value) => ParameterType::BOOLEAN,
            \is_string($value) && !mb_check_encoding($value, 'UTF-8') => ParameterType::BINARY,
            default => ParameterType::STRING,
        };
    }
}
