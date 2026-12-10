<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\IdentityError;
use App\Identity\Domain\InvalidAccount;
use App\Shared\Domain\ActorRole;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:account:create', description: 'Crée un compte propriétaire ou agent.', help: <<<'TXT'
Le mot de passe n'est jamais passé en argument (il resterait dans l'historique du shell).
Il est demandé de façon masquée, ou lu sur l'entrée standard avec <info>--password-stdin</info> :

  <info>printf '%s' "$PASSWORD" | php bin/console app:account:create jean@example.test owner --password-stdin</info>
TXT)]
final class CreateAccountCommand extends Command
{
    public function __construct(private readonly CreateAccount $createAccount)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse e-mail du compte')
            ->addArgument('role', InputArgument::REQUIRED, 'Rôle : owner ou agent')
            ->addOption('password-stdin', null, InputOption::VALUE_NONE, 'Lire le mot de passe sur l\'entrée standard au lieu de le demander');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $role = ActorRole::tryFrom($this->argument($input, 'role'));
        if (!$role instanceof ActorRole) {
            $io->error('Rôle invalide : attendu "owner" ou "agent".');

            return Command::INVALID;
        }

        $password = true === $input->getOption('password-stdin') ? $this->readStdin($input) : $this->askPassword($input, $io);
        if (null === $password) {
            return Command::FAILURE;
        }

        try {
            $accountId = ($this->createAccount)($this->argument($input, 'email'), $password, $role);
        } catch (IdentityError|InvalidAccount $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Compte %s créé (rôle %s).', $accountId, $role->value));

        return Command::SUCCESS;
    }

    private function readStdin(InputInterface $input): string
    {
        $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
        $content = stream_get_contents($stream ?? \STDIN);

        return rtrim(false === $content ? '' : $content, "\r\n");
    }

    private function askPassword(InputInterface $input, SymfonyStyle $io): ?string
    {
        if (!$input->isInteractive()) {
            $io->error('Mode non interactif : fournissez le mot de passe avec --password-stdin.');

            return null;
        }

        $password = $this->askHidden($io, 'Mot de passe');
        if ($password !== $this->askHidden($io, 'Confirmation du mot de passe')) {
            $io->error('Les deux mots de passe ne correspondent pas.');

            return null;
        }

        return $password;
    }

    private function askHidden(SymfonyStyle $io, string $label): string
    {
        $question = new Question($label);
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        $question->setTrimmable(false);
        $answer = $io->askQuestion($question);

        // Non « trimmable » pour garder les espaces du mot de passe ; seul le
        // retour à la ligne de la saisie est retiré.
        return \is_string($answer) ? rtrim($answer, "\r\n") : '';
    }

    private function argument(InputInterface $input, string $name): string
    {
        $value = $input->getArgument($name);

        return \is_string($value) ? $value : '';
    }
}
