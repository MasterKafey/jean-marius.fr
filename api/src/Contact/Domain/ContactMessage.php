<?php

declare(strict_types=1);

namespace App\Contact\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\OwnerOnly;
use App\Shared\Domain\RecordsEvents;

/**
 * Message laissé par un visiteur sur la page contact. Il arrive non lu, sans
 * acteur ni audit (le visiteur n'a pas de compte). Ensuite, seul Jean le lit,
 * change son statut ou le supprime : l'agent n'y a aucun accès. Il est
 * effacé au bout de 12 mois (PurgeContactMessages).
 */
final class ContactMessage
{
    use RecordsEvents;

    private ContactMessageStatus $status = ContactMessageStatus::Unread;

    private function __construct(
        private readonly string $id,
        private readonly ContactMessageContent $content,
        private readonly \DateTimeImmutable $receivedAt,
    ) {}

    public static function receive(string $id, ContactMessageContent $content, \DateTimeImmutable $at): self
    {
        return new self($id, $content, $at);
    }

    /**
     * Sans effet si le message a déjà ce statut.
     *
     * @throws Forbidden réservé à Jean
     */
    public function changeStatus(Actor $actor, ContactMessageStatus $status, \DateTimeImmutable $at): void
    {
        OwnerOnly::assert($actor);
        if ($status === $this->status) {
            return;
        }

        $this->status = $status;
        $this->record(ContactMessageEvent::statusChanged($this, $actor, $at));
    }

    /**
     * Enregistre la suppression ; l'effacement lui-même est fait par l'application.
     *
     * @throws Forbidden réservé à Jean
     */
    public function markDeleted(Actor $actor, \DateTimeImmutable $at): void
    {
        OwnerOnly::assert($actor);

        $this->record(ContactMessageEvent::deleted($this, $actor, $at));
    }

    public function id(): string
    {
        return $this->id;
    }

    public function content(): ContactMessageContent
    {
        return $this->content;
    }

    public function status(): ContactMessageStatus
    {
        return $this->status;
    }

    public function receivedAt(): \DateTimeImmutable
    {
        return $this->receivedAt;
    }
}
