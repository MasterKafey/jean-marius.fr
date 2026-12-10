<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Application\IdentityError;
use App\Identity\Application\IssuePersonalToken;
use App\Identity\Domain\InvalidApiToken;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:token:issue', description: 'Émet un jeton personnel (sans expiration) pour un compte.')]
final class IssueTokenCommand extends Command
{
    public function __construct(private readonly IssuePersonalToken $issuePersonalToken)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse e-mail du compte')
            ->addArgument('name', InputArgument::REQUIRED, 'Nom du jeton (usage, machine…)');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $issued = ($this->issuePersonalToken)($this->argument($input, 'email'), $this->argument($input, 'name'));
        } catch (IdentityError|InvalidApiToken $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Jeton personnel émis (identifiant %s).', $issued->id));
        $io->warning('Copiez-le maintenant : il ne sera plus jamais affiché.');
        $output->writeln($issued->token);

        return Command::SUCCESS;
    }

    private function argument(InputInterface $input, string $name): string
    {
        $value = $input->getArgument($name);

        return \is_string($value) ? $value : '';
    }
}
