<?php

declare(strict_types=1);

namespace App\Contact\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

/**
 * Action de Jean sur un message. La charge d'audit ne porte que
 * l'identifiant et le statut : jamais le nom, l'e-mail, l'objet ni le
 * message du visiteur. La réception n'est pas un événement audité.
 */
final readonly class ContactMessageEvent implements AuditableEvent
{
    private function __construct(
        private string $action,
        private string $messageId,
        private ContactMessageStatus $status,
        private Actor $actor,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public static function statusChanged(ContactMessage $message, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('contact_message.status_changed', $message->id(), $message->status(), $actor, $at);
    }

    /** Porte le dernier statut du message supprimé. */
    public static function deleted(ContactMessage $message, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('contact_message.deleted', $message->id(), $message->status(), $actor, $at);
    }

    #[\Override]
    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    #[\Override]
    public function actor(): Actor
    {
        return $this->actor;
    }

    #[\Override]
    public function auditAction(): string
    {
        return $this->action;
    }

    #[\Override]
    public function auditSubjectType(): string
    {
        return 'contact_message';
    }

    #[\Override]
    public function auditSubjectId(): string
    {
        return $this->messageId;
    }

    #[\Override]
    public function auditPayload(): array
    {
        return ['id' => $this->messageId, 'status' => $this->status->value];
    }
}
