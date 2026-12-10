<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use App\Shared\Application\EventPublisher;
use App\Shared\Domain\DomainEvent;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Publie les événements de domaine sur le bus "event.bus" (synchrone) : les
 * écouteurs s'exécutent dans le même appel, donc dans la même transaction.
 */
final readonly class MessengerEventPublisher implements EventPublisher
{
    public function __construct(private MessageBusInterface $eventBus) {}

    #[\Override]
    public function publish(DomainEvent ...$events): void
    {
        foreach ($events as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}
