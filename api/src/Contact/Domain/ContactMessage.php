<?php

declare(strict_types=1);

namespace App\Contact\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\OwnerOnly;
use App\Shared\Domain\RecordsEvents;

/**
 * Message laissé par un visiteur sur la page contact. Il arrive non lu, ou
 * indésirable s'il est mis en quarantaine, sans acteur ni audit (le visiteur
 * n'a pas de compte). Ensuite, seul Jean le lit, change son statut ou le
 * supprime : l'agent n'y a aucun accès. Il est effacé au bout de 12 mois,
 * ou de 30 jours s'il est indésirable (PurgeContactMessages). Il garde
 * l'empreinte de son texte (MessageFingerprint) pour repérer les doublons.
 */
final class ContactMessage
{
    use RecordsEvents;

    private readonly string $messageHash;

    private function __construct(
        private readonly string $id,
        private readonly ContactMessageContent $content,
        private readonly \DateTimeImmutable $receivedAt,
        private ContactMessageStatus $status,
    ) {
        $this->messageHash = MessageFingerprint::of($content->message);
    }

    /**
     * @param bool $quarantined true : reçu au statut indésirable (règle de SpamRules ou preuve ALTCHA manquante)
     */
    public static function receive(string $id, ContactMessageContent $content, \DateTimeImmutable $at, bool $quarantined = false): self
    {
        return new self($id, $content, $at, $quarantined ? ContactMessageStatus::Spam : ContactMessageStatus::Unread);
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

    /** Voir MessageFingerprint. */
    public function messageHash(): string
    {
        return $this->messageHash;
    }
}
