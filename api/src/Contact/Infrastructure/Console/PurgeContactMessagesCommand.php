<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Console;

use App\Contact\Application\PurgeContactMessages;
use App\Contact\Application\PurgeContactMessagesHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lancée chaque jour par un cron (voir README) : les messages de contact ne
 * sont pas gardés plus de 12 mois, les indésirables pas plus de 30 jours.
 */
#[AsCommand(name: 'app:contact:purge', description: 'Supprime les messages de contact reçus il y a plus de 12 mois, et les indésirables reçus il y a plus de 30 jours.')]
final class PurgeContactMessagesCommand extends Command
{
    public function __construct(private readonly PurgeContactMessagesHandler $purge)
    {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $deleted = ($this->purge)(new PurgeContactMessages());

        new SymfonyStyle($input, $output)->success(\sprintf('%d message(s) supprimé(s).', $deleted));

        return Command::SUCCESS;
    }
}
