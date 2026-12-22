<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'demo_book')]
#[ORM\Index(name: 'demo_book_author', columns: ['author', 'title', 'id'])]
final class Book
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(type: Types::STRING, length: 255)]
        public string $title,
        #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
        public ?string $author = null,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $publishedAt = null,
        #[ORM\Column(type: Types::INTEGER, nullable: true)]
        public ?int $rating = null,
    ) {
    }
}
