<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Fixtures;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Book;
use Ogmdev\InfiniteListingBundle\Tests\Application\Entity\Document;
use Symfony\Component\Uid\Uuid;

final readonly class DemoFixtures
{
    public const int BOOKS = 600;
    public const int DOCUMENTS = 120;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function reset(int $books = self::BOOKS, int $documents = self::DOCUMENTS): void
    {
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schema = new SchemaTool($this->entityManager);
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);

        $epoch = new \DateTimeImmutable('2026-01-01 08:00:00');
        for ($index = 0; $index < $books; ++$index) {
            $this->entityManager->persist(new Book(
                \sprintf('Title %02d', $index % 50),
                0 === $index % 3 ? null : \sprintf('Author %02d', $index % 17),
                0 === $index % 4 ? null : $epoch->modify(\sprintf('+%d days', $index % 40)),
                0 === $index % 5 ? null : $index % 5,
            ));
            if (0 === $index % 200) {
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }

        for ($index = 0; $index < $documents; ++$index) {
            $deposited = $epoch->modify(\sprintf('+%d days +%d hours', $index % 9, $index % 12));
            $this->entityManager->persist(new Document(
                Uuid::fromString(\sprintf('00000000-0000-7000-8000-%012d', $index + 1)),
                \sprintf('Document %03d', $index),
                $deposited,
                0 === $index % 3 ? null : $epoch->modify(\sprintf('+%d days', $index % 7))->setTime(0, 0),
                ['high', 'low', 'mid'][$index % 3],
            ));
        }

        $this->entityManager->flush();
        $this->entityManager->clear();
    }
}
