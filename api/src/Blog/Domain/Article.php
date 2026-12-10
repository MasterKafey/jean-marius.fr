<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\RecordsEvents;

/**
 * Agrégat article : contenu et cycle de vie. L'horloge est toujours passée en
 * paramètre. La version est portée par l'agrégat mais incrémentée par la
 * persistance (verrou optimiste).
 */
final class Article
{
    use RecordsEvents;

    private ArticleStatus $status = ArticleStatus::Draft;
    private int $version = 1;
    private ?\DateTimeImmutable $publishedAt = null;
    private ?PendingRevision $pendingRevision = null;

    /** @var list<string> */
    private array $formerSlugs = [];

    private \DateTimeImmutable $updatedAt;

    private function __construct(
        private readonly string $id,
        private ArticleContent $content,
        private readonly \DateTimeImmutable $createdAt,
    ) {
        $this->updatedAt = $createdAt;
    }

    /**
     * Un brouillon peut être incomplet, mais jamais invalide (titre, longueurs).
     *
     * @throws InvalidArticle
     */
    public static function create(string $id, ArticleContent $content, Actor $actor, \DateTimeImmutable $at): self
    {
        self::assertValid($content, false);

        $article = new self($id, $content, $at);
        $article->record(ArticleEvent::created($article, $actor, $at));

        return $article;
    }

    /**
     * @throws InvalidArticle contenu incomplet ou transition illégale
     */
    public function submitForReview(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertStatusIn([ArticleStatus::Draft]);
        self::assertValid($this->content, true);

        $this->status = ArticleStatus::InReview;
        $this->changed(ArticleEvent::submittedForReview($this, $actor, $at));
    }

    /**
     * @throws InvalidArticle
     */
    public function backToDraft(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertStatusIn([ArticleStatus::InReview]);

        $this->status = ArticleStatus::Draft;
        $this->changed(ArticleEvent::sentBackToDraft($this, $actor, $at));
    }

    /**
     * Sans date : on reprend la date de première publication si l'article a déjà été en ligne, sinon $at.
     * Une date passée (antidatage) ou future (programmation) est acceptée.
     *
     * @throws Forbidden
     * @throws InvalidArticle
     */
    public function publish(Actor $actor, bool $agentCanPublish, ?\DateTimeImmutable $publishedAt, \DateTimeImmutable $at): void
    {
        if (ActorRole::Agent === $actor->role && !$agentCanPublish) {
            throw Forbidden::agentCannotPublish();
        }
        if (ArticleStatus::Unpublished === $this->status) {
            self::assertOwner($actor);
        }
        $this->assertStatusIn([ArticleStatus::Draft, ArticleStatus::InReview, ArticleStatus::Unpublished]);
        self::assertValid($this->content, true);

        $previous = $this->publishedAt;
        if (!$previous instanceof \DateTimeImmutable || $previous > $at) {
            $previous = null;
        }
        $this->publishedAt = $publishedAt ?? $previous ?? $at;
        $this->status = ArticleStatus::Published;
        $this->changed(ArticleEvent::published($this, $this->publishedAt, $actor, $at));
    }

    /**
     * @throws Forbidden
     * @throws InvalidArticle
     */
    public function unpublish(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertOwner($actor);
        $this->assertStatusIn([ArticleStatus::Published]);

        $this->status = ArticleStatus::Unpublished;
        $this->changed(ArticleEvent::unpublished($this, $actor, $at));
    }

    /**
     * Enregistre la suppression ; l'effacement lui-même est fait par l'application.
     *
     * @throws Forbidden
     * @throws InvalidArticle
     */
    public function markDeleted(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertOwner($actor);
        if (ArticleStatus::Published === $this->status) {
            throw InvalidArticle::because('status', "Dépubliez l'article avant de le supprimer.");
        }

        $this->record(ArticleEvent::deleted($this, $actor, $at));
    }

    /**
     * Règle centrale : sur un article publié (même programmé), la modification
     * de l'agent, ou de Jean s'il le demande, devient l'unique révision en
     * attente et ne touche jamais le contenu en ligne. Ailleurs, elle
     * s'applique directement. La version n'est pas incrémentée ici : la
     * persistance s'en charge (verrou optimiste).
     *
     * @param array<string, mixed> $changes clés de contenu uniquement (voir ArticleContent::withChanges)
     *
     * @throws StaleVersion   $expectedVersion n'est plus la version courante (vérifié avant tout)
     * @throws InvalidArticle contenu invalide, ou incomplet pour un article publié
     */
    public function edit(array $changes, int $expectedVersion, Actor $actor, bool $asRevision, \DateTimeImmutable $at): EditOutcome
    {
        $this->assertVersion($expectedVersion);

        $online = ArticleStatus::Published === $this->status;
        $asRevision = $online && ($asRevision || ActorRole::Agent === $actor->role);
        $base = $asRevision ? ($this->pendingRevision->content ?? $this->content) : $this->content;

        $new = $this->contentWith($base, $changes, $online);
        self::assertValid($new, $online);

        if ($asRevision && $new->equals($this->content)) {
            // Revenir exactement au contenu en ligne retire la révision : jamais de révision vide.
            $this->withdrawRevision($actor, $at);

            return EditOutcome::Unchanged;
        }
        if ($new->equals($base)) {
            return EditOutcome::Unchanged;
        }

        if ($asRevision) {
            $this->pendingRevision = new PendingRevision($new, $actor->accountId, $actor->role, $at);
            $this->changed(ArticleEvent::revisionSaved($this, $this->content->changedFields($new), $actor, $at));

            return EditOutcome::RevisionSaved;
        }

        $old = $this->content;
        $this->replaceLiveContent($new);
        $this->changed(ArticleEvent::edited($this, $old->changedFields($new), $actor, $at));
        $this->rebaseRevision($old, $actor, $at);

        return EditOutcome::Applied;
    }

    /**
     * Le contenu en ligne est revalidé : une révision rebasée peut être devenue incomplète.
     *
     * @throws StaleVersion   vérifié avant tout : Jean valide la révision qu'il a vue, pas une plus récente
     * @throws Forbidden
     * @throws InvalidArticle aucune révision en attente, ou révision invalide
     */
    public function approveRevision(int $expectedVersion, Actor $actor, \DateTimeImmutable $at): void
    {
        $revision = $this->assertCanDecide($expectedVersion, $actor);
        self::assertValid($revision->content, ArticleStatus::Published === $this->status);

        $fields = $this->content->changedFields($revision->content);
        $this->replaceLiveContent($revision->content);
        $this->pendingRevision = null;
        $this->changed(ArticleEvent::revisionApproved($this, $fields, $actor, $at));
    }

    /**
     * @throws StaleVersion   vérifié avant tout
     * @throws Forbidden
     * @throws InvalidArticle aucune révision en attente
     */
    public function rejectRevision(int $expectedVersion, Actor $actor, \DateTimeImmutable $at): void
    {
        $revision = $this->assertCanDecide($expectedVersion, $actor);

        $this->pendingRevision = null;
        $this->changed(ArticleEvent::revisionRejected($this, $this->content->changedFields($revision->content), $actor, $at));
    }

    public function pendingRevision(): ?PendingRevision
    {
        return $this->pendingRevision;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function status(): ArticleStatus
    {
        return $this->status;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function content(): ArticleContent
    {
        return $this->content;
    }

    public function publishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Dernier changement de l'article : contenu, statut ou révision en attente.
     */
    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isVisibleAt(\DateTimeImmutable $now): bool
    {
        return ArticleStatus::Published === $this->status
            && $this->publishedAt instanceof \DateTimeImmutable
            && $this->publishedAt <= $now;
    }

    /**
     * @return list<string>
     */
    public function formerSlugs(): array
    {
        return $this->formerSlugs;
    }

    /**
     * Remplace le contenu en ligne. Si l'article a déjà été publié, son URL est
     * connue : l'ancien slug rejoint formerSlugs (redirection 308) et le
     * nouveau en sort. Le slug courant n'y figurant jamais, pas de doublon.
     */
    private function replaceLiveContent(ArticleContent $new): void
    {
        $old = $this->content->slug->value;
        $this->content = $new;
        if ($old === $new->slug->value || !$this->publishedAt instanceof \DateTimeImmutable) {
            return;
        }

        $kept = array_filter($this->formerSlugs, static fn(string $slug): bool => $slug !== $new->slug->value);
        $this->formerSlugs = [...$kept, $old];
    }

    /**
     * Après une modification directe, la révision en attente reprend les champs
     * changés qu'elle n'avait pas touchés ; sur un conflit, elle garde sa
     * valeur (le diff le montre). Si elle rejoint le contenu en ligne, elle est retirée.
     */
    private function rebaseRevision(ArticleContent $oldLive, Actor $actor, \DateTimeImmutable $at): void
    {
        $revision = $this->pendingRevision;
        if (!$revision instanceof PendingRevision) {
            return;
        }

        $rebased = $revision->content->rebase($oldLive, $this->content);
        if ($rebased->equals($this->content)) {
            $this->withdrawRevision($actor, $at);

            return;
        }
        $this->pendingRevision = new PendingRevision($rebased, $revision->authorId, $revision->authorRole, $revision->createdAt);
    }

    private function withdrawRevision(Actor $actor, \DateTimeImmutable $at): void
    {
        if (!$this->pendingRevision instanceof PendingRevision) {
            return;
        }

        $this->pendingRevision = null;
        $this->changed(ArticleEvent::revisionWithdrawn($this, $actor, $at));
    }

    /**
     * Tout événement qui change l'article (contenu, statut, révision) le date.
     */
    private function changed(ArticleEvent $event): void
    {
        $this->updatedAt = $event->occurredAt();
        $this->record($event);
    }

    private function assertVersion(int $expectedVersion): void
    {
        if ($expectedVersion !== $this->version) {
            throw StaleVersion::create();
        }
    }

    private function assertCanDecide(int $expectedVersion, Actor $actor): PendingRevision
    {
        $this->assertVersion($expectedVersion);
        $this->assertOwner($actor);

        return $this->pendingRevision ?? throw InvalidArticle::because('revision', 'Aucune révision en attente.');
    }

    /**
     * @param list<ArticleStatus> $allowed
     */
    private function assertStatusIn(array $allowed): void
    {
        if (!\in_array($this->status, $allowed, true)) {
            throw InvalidArticle::because('status', \sprintf('Action impossible : l\'article est « %s ».', $this->status->label()));
        }
    }

    private function assertOwner(Actor $actor): void
    {
        if (ActorRole::Owner !== $actor->role) {
            throw Forbidden::ownerOnly();
        }
    }

    /**
     * Un slug mal formé ne masque pas les autres violations : elles sont
     * calculées sans lui et réunies avec celle du slug.
     *
     * @param array<string, mixed> $changes
     *
     * @throws InvalidArticle
     */
    private function contentWith(ArticleContent $base, array $changes, bool $forPublication): ArticleContent
    {
        try {
            return $base->withChanges($changes);
        } catch (InvalidArticle $slug) {
            $others = $base->withChanges(array_diff_key($changes, ['slug' => true]))->violations($forPublication);

            throw InvalidArticle::withViolations([...$slug->violations, ...$others]);
        }
    }

    private static function assertValid(ArticleContent $content, bool $forPublication): void
    {
        $violations = $content->violations($forPublication);
        if ([] !== $violations) {
            throw InvalidArticle::withViolations($violations);
        }
    }
}
