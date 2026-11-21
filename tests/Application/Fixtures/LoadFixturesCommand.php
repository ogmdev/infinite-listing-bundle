<?php

declare(strict_types=1);

namespace Ogmdev\InfiniteListingBundle\Tests\Application\Fixtures;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('demo:fixtures', 'Recreate the demo schema and load its books and documents')]
final readonly class LoadFixturesCommand
{
    public function __construct(private DemoFixtures $fixtures)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option] int $books = DemoFixtures::BOOKS): int
    {
        $this->fixtures->reset($books);
        $io->success(\sprintf('%d books and %d documents loaded.', $books, DemoFixtures::DOCUMENTS));

        return Command::SUCCESS;
    }
}
