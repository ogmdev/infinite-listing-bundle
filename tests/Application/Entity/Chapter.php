<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'demo_chapter')]
final class Chapter
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Book::class, inversedBy: 'chapters')]
        #[ORM\JoinColumn(nullable: false)]
        public Book $book,
    ) {
    }
}
