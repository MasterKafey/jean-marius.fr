<?php

declare(strict_types=1);

namespace App\Pages\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

/**
 * Un seul type pour tous les événements d'une page : ils ne diffèrent que
 * par l'action et la charge d'audit. La charge ne contient jamais les blocs
 * eux-mêmes : seulement les champs changés (blocks[<id>], seoTitle, description).
 */
final readonly class PageEvent implements AuditableEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        private string $action,
        private PageKey $key,
        private array $payload,
        private Actor $actor,
        private \DateTimeImmutable $occurredAt,
    ) {}

    /**
     * @param list<string> $fields
     */
    public static function edited(Page $page, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('page.edited', $page->key(), ['fields' => $fields], $actor, $at);
    }

    /**
     * @param list<string> $fields champs de la révision qui diffèrent du contenu en ligne
     */
    public static function revisionSaved(Page $page, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('page.revision_saved', $page->key(), ['fields' => $fields, 'authorRole' => $actor->role->value], $actor, $at);
    }

    /**
     * @param list<string> $fields
     */
    public static function revisionApproved(Page $page, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('page.revision_approved', $page->key(), ['fields' => $fields], $actor, $at);
    }

    /**
     * @param list<string> $fields
     */
    public static function revisionRejected(Page $page, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('page.revision_rejected', $page->key(), ['fields' => $fields], $actor, $at);
    }

    /**
     * La révision en attente rejoint le contenu en ligne : elle est retirée.
     */
    public static function revisionWithdrawn(Page $page, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('page.revision_withdrawn', $page->key(), ['authorRole' => $actor->role->value], $actor, $at);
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
        return 'page';
    }

    #[\Override]
    public function auditSubjectId(): string
    {
        return $this->key->value;
    }

    #[\Override]
    public function auditPayload(): array
    {
        return $this->payload;
    }
}
