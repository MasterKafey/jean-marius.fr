<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Application\PurgeExpiredTokens;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lancée chaque jour par le cron de production : une ligne simple, lisible
 * dans les journaux.
 */
#[AsCommand(name: 'app:token:purge', description: 'Supprime les jetons expirés.')]
final class PurgeTokensCommand extends Command
{
    public function __construct(private readonly PurgeExpiredTokens $purge)
    {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(\sprintf('%d jetons supprimés.', ($this->purge)()));

        return Command::SUCCESS;
    }
}
