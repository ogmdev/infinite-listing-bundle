<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Ogmdev\InfiniteListingBundle\Cursor\CursorPayload;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;

/**
 * @internal
 */
final readonly class Segment
{
    /**
     * @param list<ResolvedColumn> $ordered
     */
    private function __construct(
        public ?string $condition,
        public array $ordered,
        public int $skipped,
        private ?bool $holdsLeadingNulls,
    ) {
    }

    /**
     * @param non-empty-list<ResolvedColumn> $columns
     *
     * @return non-empty-list<self>
     */
    public static function of(array $columns): array
    {
        $leading = $columns[0];
        if (!$leading->nullable) {
            return [new self(null, $columns, 0, null)];
        }

        $rest = \array_slice($columns, 1);
        $values = new self(\sprintf('%s IS NOT NULL', $leading->expression), [$leading->asNotNullable(), ...$rest], 0, false);
        $nulls = new self(\sprintf('%s IS NULL', $leading->expression), $rest, 1, true);

        return Nulls::Last === $leading->nulls ? [$values, $nulls] : [$nulls, $values];
    }

    public function holds(CursorPayload $cursor): bool
    {
        return null === $this->holdsLeadingNulls || $this->holdsLeadingNulls === (null === ($cursor->values[0] ?? null));
    }

    /**
     * @return list<int|float|string|bool|null>
     */
    public function seekValues(CursorPayload $cursor): array
    {
        return \array_slice($cursor->values, $this->skipped);
    }
}
