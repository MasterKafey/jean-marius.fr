<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\RecordsEvents;
use App\Shared\Domain\Revision\EditOutcome;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Revision\RevisionRules;
use App\Shared\Domain\Revision\StaleVersion;

/**
 * Agrégat article : contenu et cycle de vie. L'horloge est toujours passée en
 * paramètre. La version est portée par l'agrégat mais incrémentée par la
 * persistance (verrou optimiste).
 */
final class Article
{
    use RecordsEvents;

    private PublicationStatus $status = PublicationStatus::Draft;
    private int $version = 1;
    private ?\DateTimeImmutable $publishedAt = null;
    /** @var PendingRevision<ArticleContent>|null */
    private ?PendingRevision $pendingRevision = null;

    /** @var list<string> */
    private array $formerSlugs = [];

    private \DateTimeImmutable $updatedAt;

    /** Dernier changement visible du contenu en ligne (jamais une révision ni un brouillon). */
    private \DateTimeImmutable $contentUpdatedAt;

    private function __construct(
        private readonly string $id,
        private ArticleContent $content,
        private readonly \DateTimeImmutable $createdAt,
    ) {
        $this->updatedAt = $createdAt;
        $this->contentUpdatedAt = $createdAt;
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
        $this->assertStatusIn([PublicationStatus::Draft]);
        self::assertValid($this->content, true);

        $this->status = PublicationStatus::InReview;
        $this->changed(ArticleEvent::submittedForReview($this, $actor, $at));
    }

    /**
     * @throws InvalidArticle
     */
    public function backToDraft(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertStatusIn([PublicationStatus::InReview]);

        $this->status = PublicationStatus::Draft;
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
        if (PublicationStatus::Unpublished === $this->status) {
            RevisionRules::assertOwner($actor);
        }
        $this->assertStatusIn([PublicationStatus::Draft, PublicationStatus::InReview, PublicationStatus::Unpublished]);
        self::assertValid($this->content, true);

        $previous = $this->publishedAt;
        if (!$previous instanceof \DateTimeImmutable || $previous > $at) {
            $previous = null;
        }
        $this->publishedAt = $publishedAt ?? $previous ?? $at;
        $this->status = PublicationStatus::Published;
        $this->contentUpdatedAt = $at;
        $this->changed(ArticleEvent::published($this, $this->publishedAt, $actor, $at));
    }

    /**
     * @throws Forbidden
     * @throws InvalidArticle
     */
    public function unpublish(Actor $actor, \DateTimeImmutable $at): void
    {
        RevisionRules::assertOwner($actor);
        $this->assertStatusIn([PublicationStatus::Published]);

        $this->status = PublicationStatus::Unpublished;
        $this->contentUpdatedAt = $at;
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
        RevisionRules::assertOwner($actor);
        if (PublicationStatus::Published === $this->status) {
            throw InvalidArticle::because('status', "Dépubliez l'article avant de le supprimer.");
        }

        $this->record(ArticleEvent::deleted($this, $actor, $at));
    }

    /**
     * Règle centrale (voir RevisionRules) : sur un article publié (même
     * programmé), la modification de l'agent, ou de Jean s'il le demande,
     * devient l'unique révision en attente et ne touche jamais le contenu en
     * ligne. Ailleurs, elle s'applique directement. La version n'est pas
     * incrémentée ici : la persistance s'en charge (verrou optimiste).
     *
     * @param array<string, mixed> $changes clés de contenu uniquement (voir ArticleContent::withChanges)
     *
     * @throws StaleVersion   $expectedVersion n'est plus la version courante (vérifié avant tout)
     * @throws InvalidArticle contenu invalide, ou incomplet pour un article publié
     */
    public function edit(array $changes, int $expectedVersion, Actor $actor, bool $asRevision, \DateTimeImmutable $at): EditOutcome
    {
        $this->assertVersion($expectedVersion);

        $online = PublicationStatus::Published === $this->status;
        $toRevision = RevisionRules::routesToRevision($online, $asRevision, $actor, $this->pendingRevision);
        $base = RevisionRules::base($this->content, $this->pendingRevision, $toRevision);

        $new = $this->contentWith($base, $changes, $online);
        self::assertValid($new, $online);

        $step = RevisionRules::edit($this->content, $this->pendingRevision, $new, $toRevision, $actor, $at);
        $this->pendingRevision = $step->pending;
        if (EditOutcome::Applied === $step->outcome) {
            $this->replaceLiveContent($step->live);
            $this->touchLiveContent($at);
            $this->changed(ArticleEvent::edited($this, $step->changedFields, $actor, $at));
        }
        if (EditOutcome::RevisionSaved === $step->outcome) {
            $this->changed(ArticleEvent::revisionSaved($this, $step->changedFields, $actor, $at));
        }
        if ($step->withdrawn) {
            $this->changed(ArticleEvent::revisionWithdrawn($this, $actor, $at));
        }

        return $step->outcome;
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
        self::assertValid($revision->content, PublicationStatus::Published === $this->status);

        $fields = $this->content->changedFields($revision->content);
        $this->replaceLiveContent($revision->content);
        $this->touchLiveContent($at);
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

    /**
     * @return PendingRevision<ArticleContent>|null
     */
    public function pendingRevision(): ?PendingRevision
    {
        return $this->pendingRevision;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function status(): PublicationStatus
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

    /**
     * Date du dernier changement de ce que le public voit : publication,
     * dépublication, modification directe ou révision approuvée d'un contenu
     * en ligne. Ni une révision proposée ou rejetée, ni un brouillon ne la déplacent.
     */
    public function contentUpdatedAt(): \DateTimeImmutable
    {
        return $this->contentUpdatedAt;
    }

    public function isVisibleAt(\DateTimeImmutable $now): bool
    {
        return PublicationStatus::Published === $this->status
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
     * Tout événement qui change l'article (contenu, statut, révision) le date.
     */
    private function changed(ArticleEvent $event): void
    {
        $this->updatedAt = $event->occurredAt();
        $this->record($event);
    }

    private function touchLiveContent(\DateTimeImmutable $at): void
    {
        if (PublicationStatus::Published === $this->status) {
            $this->contentUpdatedAt = $at;
        }
    }

    private function assertVersion(int $expectedVersion): void
    {
        if ($expectedVersion !== $this->version) {
            throw StaleVersion::create();
        }
    }

    /**
     * @return PendingRevision<ArticleContent>
     */
    private function assertCanDecide(int $expectedVersion, Actor $actor): PendingRevision
    {
        $this->assertVersion($expectedVersion);
        RevisionRules::assertOwner($actor);

        return $this->pendingRevision ?? throw InvalidArticle::because('revision', 'Aucune révision en attente.');
    }

    /**
     * @param list<PublicationStatus> $allowed
     */
    private function assertStatusIn(array $allowed): void
    {
        if (!\in_array($this->status, $allowed, true)) {
            throw InvalidArticle::because('status', \sprintf('Action impossible : l\'article est « %s ».', $this->status->label()));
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
