<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Command\Encryption;

use CrudKit\Bundle\User\EmailIndex;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Only the wrapped key is printed: it is useless without the master key.
 */
#[AsCommand(name: 'core:encryption:index-key', description: 'Create the value of crud_kit.encryption.index_key, once per application')]
final class IndexKeyCommand
{
    public function __construct(
        private readonly EmailIndex $index,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln($this->index->generateKey());
        $io->getErrorStyle()->warning('Keep it for good, with a backup: with another one, no user would be found by address.');

        return Command::SUCCESS;
    }
}
