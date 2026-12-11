<?php

declare(strict_types=1);

namespace App\Reviews\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\RecordsEvents;
use App\Shared\Domain\Revision\StaleVersion;

/**
 * Agrégat avis client. L'agent prépare les avis ; Jean seul les affiche sur
 * le site (immédiat, sans révision), les deux rôles peuvent les en retirer.
 * Une fois l'avis affiché, seul Jean peut changer ses mots (texte, auteur,
 * rôle de l'auteur) : les autres champs restent ouverts à l'agent. Retirer,
 * réécrire puis remettre en ligne passe donc toujours par Jean. La version
 * est portée par l'agrégat mais incrémentée par la persistance (verrou
 * optimiste).
 */
final class Review
{
    use RecordsEvents;

    /** Champs qu'un avis affiché ne laisse changer qu'à Jean. */
    private const array OWNER_ONLY_WHEN_SELECTED = ['author', 'authorRole', 'text'];

    private bool $selected = false;
    private int $version = 1;
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        private readonly string $id,
        private ReviewContent $content,
        private readonly \DateTimeImmutable $createdAt,
    ) {
        $this->updatedAt = $createdAt;
    }

    public static function create(string $id, ReviewContent $content, Actor $actor, \DateTimeImmutable $at): self
    {
        $review = new self($id, $content, $at);
        $review->record(ReviewEvent::created($review, $actor, $at));

        return $review;
    }

    /**
     * Sans changement réel (mêmes valeurs une fois rognées), rien n'est enregistré.
     *
     * @param array<string, mixed> $changes clés de contenu uniquement (voir ReviewContent::withChanges)
     *
     * @throws StaleVersion  $expectedVersion n'est plus la version courante (vérifié avant tout)
     * @throws InvalidReview
     * @throws Forbidden     l'agent change les mots d'un avis affiché
     */
    public function edit(array $changes, int $expectedVersion, Actor $actor, \DateTimeImmutable $at): void
    {
        if ($expectedVersion !== $this->version) {
            throw StaleVersion::create();
        }

        $new = $this->content->withChanges($changes, $at);
        $fields = $this->content->changedFields($new);
        if ([] === $fields) {
            return;
        }
        if ($this->selected && ActorRole::Agent === $actor->role && [] !== array_intersect($fields, self::OWNER_ONLY_WHEN_SELECTED)) {
            throw Forbidden::ownerOnly();
        }

        $this->content = $new;
        $this->changed(ReviewEvent::edited($this, $fields, $actor, $at));
    }

    /**
     * Affiche l'avis sur le site ; sans effet s'il l'est déjà. Réservé à
     * Jean : l'agent prépare les avis, Jean seul les publie. Le droit est
     * vérifié avant l'état.
     *
     * @throws Forbidden
     */
    public function select(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertOwner($actor);
        if ($this->selected) {
            return;
        }

        $this->selected = true;
        $this->changed(ReviewEvent::selected($this, $actor, $at));
    }

    /**
     * Retire l'avis du site ; sans effet s'il n'y est pas. Ouvert aux deux
     * rôles : retirer ne publie rien.
     */
    public function unselect(Actor $actor, \DateTimeImmutable $at): void
    {
        if (!$this->selected) {
            return;
        }

        $this->selected = false;
        $this->changed(ReviewEvent::unselected($this, $actor, $at));
    }

    /**
     * Enregistre la suppression ; l'effacement lui-même est fait par l'application.
     *
     * @throws Forbidden
     */
    public function markDeleted(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertOwner($actor);

        $this->record(ReviewEvent::deleted($this, $actor, $at));
    }

    public function id(): string
    {
        return $this->id;
    }

    public function content(): ReviewContent
    {
        return $this->content;
    }

    public function isSelected(): bool
    {
        return $this->selected;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @throws Forbidden
     */
    private function assertOwner(Actor $actor): void
    {
        if (ActorRole::Owner !== $actor->role) {
            throw Forbidden::ownerOnly();
        }
    }

    private function changed(ReviewEvent $event): void
    {
        $this->updatedAt = $event->occurredAt();
        $this->record($event);
    }
}
