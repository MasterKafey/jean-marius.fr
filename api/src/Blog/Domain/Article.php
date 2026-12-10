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

    /** @var list<string> */
    private array $formerSlugs = [];

    private function __construct(
        private readonly string $id,
        private ArticleContent $content,
    ) {}

    /**
     * Un brouillon peut être incomplet, mais jamais invalide (titre, longueurs).
     *
     * @throws InvalidArticle
     */
    public static function create(string $id, ArticleContent $content, Actor $actor, \DateTimeImmutable $at): self
    {
        self::assertValid($content, false);

        $article = new self($id, $content);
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
        $this->record(ArticleEvent::submittedForReview($this, $actor, $at));
    }

    /**
     * @throws InvalidArticle
     */
    public function backToDraft(Actor $actor, \DateTimeImmutable $at): void
    {
        $this->assertStatusIn([ArticleStatus::InReview]);

        $this->status = ArticleStatus::Draft;
        $this->record(ArticleEvent::sentBackToDraft($this, $actor, $at));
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
        $this->record(ArticleEvent::published($this, $this->publishedAt, $actor, $at));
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
        $this->record(ArticleEvent::unpublished($this, $actor, $at));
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

    private static function assertValid(ArticleContent $content, bool $forPublication): void
    {
        $violations = $content->violations($forPublication);
        if ([] !== $violations) {
            throw InvalidArticle::withViolations($violations);
        }
    }
}
