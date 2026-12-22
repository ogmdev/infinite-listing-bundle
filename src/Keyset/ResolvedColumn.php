<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Keyset;

use Doctrine\DBAL\ParameterType;
use Ogmdev\InfiniteListingBundle\Listing\Nulls;

/**
 * @internal
 */
final readonly class ResolvedColumn
{
    public function __construct(
        public string $expression,
        public ?string $type,
        public Nulls $nulls,
        public bool $nullable,
        public ?ParameterType $bindingType = null,
        public bool $inListedTable = false,
    ) {
    }

    public function withBindingType(?ParameterType $bindingType): self
    {
        return new self($this->expression, $this->type, $this->nulls, $this->nullable, $bindingType, $this->inListedTable);
    }

    public function asNotNullable(): self
    {
        return new self($this->expression, $this->type, $this->nulls, false, $this->bindingType, $this->inListedTable);
    }
}
