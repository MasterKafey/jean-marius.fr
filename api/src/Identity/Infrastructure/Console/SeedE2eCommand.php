<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Application\CreateAccount;
use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Shared\Domain\ActorRole;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Comptes jetables des tests de bout en bout. Identifiants publics et sans
 * valeur : la commande refuse de tourner hors APP_ENV=test.
 */
#[AsCommand(name: 'app:e2e:seed', description: 'Crée les comptes des tests e2e (APP_ENV=test uniquement).')]
final class SeedE2eCommand extends Command
{
    public const string PASSWORD = 'e2e-password-0123456789';

    private const array ACCOUNTS = [
        'owner@e2e.test' => ActorRole::Owner,
        'agent@e2e.test' => ActorRole::Agent,
    ];

    public function __construct(
        private readonly CreateAccount $createAccount,
        private readonly AccountRepository $accounts,
        #[Autowire(param: 'kernel.environment')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ('test' !== $this->environment) {
            $io->error('Refusé : cette commande ne s\'exécute qu\'avec APP_ENV=test.');

            return Command::FAILURE;
        }

        foreach (self::ACCOUNTS as $email => $role) {
            if ($this->accounts->ofEmail($email) instanceof Account) {
                continue;
            }
            ($this->createAccount)($email, self::PASSWORD, $role);
        }

        $io->success('Comptes e2e prêts.');

        return Command::SUCCESS;
    }
}
