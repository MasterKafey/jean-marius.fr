<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessageNotFound;
use App\Contact\Domain\ContactMessageRepository;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\OwnerOnly;
use Psr\Clock\ClockInterface;

/**
 * Le contrôleur enveloppe l'appel dans une transaction : effacement et ligne
 * d'audit sont écrits ensemble ou pas du tout.
 */
final readonly class DeleteContactMessageHandler
{
    public function __construct(
        private ContactMessageRepository $messages,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws Forbidden              réservé à Jean, vérifié avant la recherche
     * @throws ContactMessageNotFound
     */
    public function __invoke(DeleteContactMessage $command): void
    {
        OwnerOnly::assert($command->actor);
        $message = $this->messages->get($command->messageId);
        $message->markDeleted($command->actor, $this->clock->now());

        $events = $message->pullEvents();
        $this->messages->delete($message);
        $this->events->publish(...$events);
    }
}
