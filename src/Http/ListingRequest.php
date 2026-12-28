<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Http;

use Ogmdev\InfiniteListingBundle\Cursor\CursorPayload;
use Ogmdev\InfiniteListingBundle\Keyset\Window;
use Ogmdev\InfiniteListingBundle\Listing\Direction;
use Ogmdev\InfiniteListingBundle\Listing\ListingDefinition;
use Ogmdev\InfiniteListingBundle\Listing\ListingSource;

final readonly class ListingRequest
{
    /**
     * @internal
     *
     * @param array<string, mixed> $query
     */
    public function __construct(
        public ListingDefinition $definition,
        public ListingSource $source,
        public string $sort,
        public Direction $direction,
        public ?CursorPayload $after,
        public ?CursorPayload $until,
        public bool $fragment,
        public string $path,
        public array $query,
    ) {
    }

    /**
     * @internal
     */
    public function window(): Window
    {
        return new Window(
            $this->sort,
            $this->direction,
            $this->after,
            $this->until,
            !$this->fragment && $this->definition->countTotal,
        );
    }

    public function sortUrl(string $sort): string
    {
        $direction = $sort === $this->sort ? $this->direction->reversed() : $this->definition->defaultDirectionOf($sort);

        return $this->url([
            $this->definition->parameters['sort'] => $sort,
            $this->definition->parameters['direction'] => $direction->value,
        ]);
    }

    public function cursorUrl(string $cursor): string
    {
        return $this->url($this->sortParameters() + [$this->definition->parameters['cursor'] => $cursor]);
    }

    public function untilUrl(string $cursor): string
    {
        return $this->url($this->sortParameters() + [$this->definition->parameters['until'] => $cursor]);
    }

    public function firstBatchUrl(): string
    {
        return $this->url($this->sortParameters());
    }

    /**
     * @return array<string, string>
     */
    private function sortParameters(): array
    {
        if ('' === $this->definition->parameters['sort']) {
            return [];
        }

        return [
            $this->definition->parameters['sort'] => $this->sort,
            $this->definition->parameters['direction'] => $this->direction->value,
        ];
    }

    /**
     * @param array<string, string> $parameters
     */
    private function url(array $parameters): string
    {
        $query = $this->query;
        foreach ($this->definition->parameters as $name) {
            unset($query[$name]);
        }

        return $this->path.'?'.http_build_query($query + $parameters, '', '&', \PHP_QUERY_RFC3986);
    }
}
