<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ogmdev\InfiniteListingBundle\Tests\Application\Doctrine\PriorityType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'demo_document')]
final class Document
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'uuid')]
        public private(set) Uuid $id,
        #[ORM\Column(type: Types::STRING, length: 255)]
        public string $label,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public \DateTimeImmutable $depositedAt,
        #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $documentDate = null,
        #[ORM\Column(type: PriorityType::NAME)]
        public string $priority = 'low',
    ) {
    }
}
