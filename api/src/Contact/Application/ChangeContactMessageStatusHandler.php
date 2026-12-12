<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessageNotFound;
use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Domain\ContactMessageStatus;
use App\Contact\Domain\InvalidContactMessage;
use App\Shared\Application\EventPublisher;
use App\Shared\Application\RequestShape;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\OwnerOnly;
use Psr\Clock\ClockInterface;

/**
 * Le contrôleur enveloppe l'appel dans une transaction : statut et ligne
 * d'audit (écouteur synchrone) sont écrits ensemble ou pas du tout.
 */
final readonly class ChangeContactMessageStatusHandler
{
    public function __construct(
        private ContactMessageRepository $messages,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    /**
     * Le droit est vérifié en premier, puis le statut, puis l'existence du
     * message. Sans effet (ni écriture ni audit) si le statut est déjà celui-là.
     *
     * @throws Forbidden
     * @throws InvalidContactMessage  statut inconnu
     * @throws ContactMessageNotFound
     */
    public function __invoke(ChangeContactMessageStatus $command): ContactMessageView
    {
        OwnerOnly::assert($command->actor);
        $status = ContactMessageStatus::tryFrom($command->status)
            ?? throw InvalidContactMessage::because('status', RequestShape::INVALID);

        $message = $this->messages->get($command->messageId);
        $message->changeStatus($command->actor, $status, $this->clock->now());

        $events = $message->pullEvents();
        if ([] !== $events) {
            $this->messages->save($message);
            $this->events->publish(...$events);
        }

        return ContactMessageView::from($message);
    }
}
