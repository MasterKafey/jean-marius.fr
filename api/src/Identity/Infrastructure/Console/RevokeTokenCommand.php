<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Application\IdentityError;
use App\Identity\Application\RevokeToken;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:token:revoke', description: 'Révoque un jeton par son identifiant.')]
final class RevokeTokenCommand extends Command
{
    public function __construct(private readonly RevokeToken $revokeToken)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('tokenId', InputArgument::REQUIRED, 'Identifiant du jeton (affiché à l\'émission)');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $tokenId = $this->argument($input, 'tokenId');

        try {
            ($this->revokeToken)($tokenId);
        } catch (IdentityError $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Jeton %s révoqué.', $tokenId));

        return Command::SUCCESS;
    }

    private function argument(InputInterface $input, string $name): string
    {
        $value = $input->getArgument($name);

        return \is_string($value) ? $value : '';
    }
}
