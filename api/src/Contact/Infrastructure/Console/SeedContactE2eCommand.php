<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Console;

use App\Contact\Application\ChangeContactMessageStatus;
use App\Contact\Application\ChangeContactMessageStatusHandler;
use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageContent;
use App\Contact\Domain\ContactMessageNotFound;
use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Domain\ContactMessageStatus;
use App\Identity\Application\ActorOfEmail;
use App\Shared\Domain\Actor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Deux messages de contact fictifs pour les tests de bout en bout : un non
 * lu et un lu (passé « Lu » au nom du compte e2e de Jean, comme dans
 * l'admin). Adresses en @e2e.test, contenu d'exemple. Refuse de tourner hors
 * APP_ENV=test ; relancée, elle ne recrée rien (identifiants fixes).
 */
#[AsCommand(name: 'app:e2e:seed-contact', description: 'Crée les messages de contact fictifs des tests e2e (APP_ENV=test uniquement, après app:e2e:seed).')]
final class SeedContactE2eCommand extends Command
{
    public const string OWNER_EMAIL = 'owner@e2e.test';

    public const string UNREAD_ID = '5eed0000-0000-4000-8000-000000000201';
    public const string READ_ID = '5eed0000-0000-4000-8000-000000000202';

    /** Antidatés : jamais dans le futur d'un passage e2e. */
    public const string UNREAD_RECEIVED_AT = '2026-12-02T10:00:00+01:00';
    public const string READ_RECEIVED_AT = '2026-12-01T10:00:00+01:00';

    public function __construct(
        private readonly ActorOfEmail $actorOfEmail,
        private readonly ContactMessageRepository $messages,
        private readonly ChangeContactMessageStatusHandler $changeStatus,
        private readonly EntityManagerInterface $entityManager,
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

        $owner = ($this->actorOfEmail)(self::OWNER_EMAIL);
        if (!$owner instanceof Actor) {
            $io->error('Compte ' . self::OWNER_EMAIL . ' introuvable : lancez d\'abord app:e2e:seed.');

            return Command::FAILURE;
        }

        $this->entityManager->wrapInTransaction(function () use ($owner): void {
            $this->message(self::UNREAD_ID, self::UNREAD_RECEIVED_AT, [
                'name' => 'Visiteur Exemple',
                'email' => 'visiteur@e2e.test',
                'subject' => 'Exemple de message non lu',
                'message' => "Bonjour,\nCeci est un message d'exemple, encore non lu.",
            ]);
            $this->message(self::READ_ID, self::READ_RECEIVED_AT, [
                'name' => 'Lectrice Exemple',
                'email' => 'lectrice@e2e.test',
                'subject' => 'Exemple de message lu',
                'message' => "Bonjour,\nCeci est un message d'exemple, déjà lu.",
            ], $owner);
        });

        $io->success('Messages de contact e2e prêts.');

        return Command::SUCCESS;
    }

    /**
     * Reçu à l'instant donné ; avec $readBy, passé « Lu » par ce compte.
     * Existant (même identifiant), il est laissé tel quel.
     *
     * @param array{name: string, email: string, subject: string, message: string} $fields
     */
    private function message(string $id, string $receivedAt, array $fields, ?Actor $readBy = null): void
    {
        try {
            $this->messages->get($id);

            return;
        } catch (ContactMessageNotFound) {
        }

        $this->messages->save(ContactMessage::receive(
            $id,
            ContactMessageContent::fromArray($fields),
            new \DateTimeImmutable($receivedAt),
        ));
        if ($readBy instanceof Actor) {
            ($this->changeStatus)(new ChangeContactMessageStatus($id, ContactMessageStatus::Read->value, $readBy));
        }
    }
}
