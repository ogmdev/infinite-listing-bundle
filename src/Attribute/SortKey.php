<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Attribute;

use Ogmdev\InfiniteListingBundle\Listing\Direction;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class SortKey
{
    /** @var non-empty-list<Column> */
    public array $columns;

    /**
     * @param string|Column|list<string|Column> $columns
     */
    public function __construct(
        public string $name,
        string|Column|array $columns,
        public ?Direction $defaultDirection = null,
    ) {
        $normalized = [];
        foreach (\is_array($columns) ? $columns : [$columns] as $column) {
            $normalized[] = $column instanceof Column ? $column : new Column($column);
        }
        if ([] === $normalized) {
            throw new \InvalidArgumentException(\sprintf('The sort key "%s" needs at least one column.', $name));
        }

        $this->columns = $normalized;
    }
}
