<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

/**
 * Un seul type pour tous les événements d'un article : ils ne diffèrent que
 * par l'action et la charge d'audit. Un constructeur nommé par action. La
 * charge ne contient jamais le corps de l'article : le journal reste léger.
 */
final readonly class ArticleEvent implements AuditableEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        private string $action,
        private string $articleId,
        private array $payload,
        private Actor $actor,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public static function created(Article $article, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('article.created', $article, null, $actor, $at);
    }

    public static function submittedForReview(Article $article, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('article.submitted_for_review', $article, null, $actor, $at);
    }

    public static function sentBackToDraft(Article $article, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('article.sent_back_to_draft', $article, null, $actor, $at);
    }

    public static function published(Article $article, \DateTimeImmutable $publishedAt, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('article.published', $article, $publishedAt, $actor, $at);
    }

    public static function unpublished(Article $article, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('article.unpublished', $article, null, $actor, $at);
    }

    public static function deleted(Article $article, Actor $actor, \DateTimeImmutable $at): self
    {
        return self::of('article.deleted', $article, null, $actor, $at);
    }

    /**
     * @param list<string> $fields
     */
    public static function edited(Article $article, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('article.edited', $article->id(), ['fields' => $fields, 'slug' => $article->content()->slug->value], $actor, $at);
    }

    /**
     * @param list<string> $fields champs de la révision qui diffèrent du contenu en ligne
     */
    public static function revisionSaved(Article $article, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('article.revision_saved', $article->id(), ['fields' => $fields, 'authorRole' => $actor->role->value], $actor, $at);
    }

    /**
     * @param list<string> $fields
     */
    public static function revisionApproved(Article $article, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('article.revision_approved', $article->id(), ['fields' => $fields], $actor, $at);
    }

    /**
     * @param list<string> $fields
     */
    public static function revisionRejected(Article $article, array $fields, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('article.revision_rejected', $article->id(), ['fields' => $fields], $actor, $at);
    }

    /**
     * La révision en attente rejoint le contenu en ligne : elle est retirée.
     */
    public static function revisionWithdrawn(Article $article, Actor $actor, \DateTimeImmutable $at): self
    {
        return new self('article.revision_withdrawn', $article->id(), ['authorRole' => $actor->role->value], $actor, $at);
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
        return 'article';
    }

    #[\Override]
    public function auditSubjectId(): string
    {
        return $this->articleId;
    }

    #[\Override]
    public function auditPayload(): array
    {
        return $this->payload;
    }

    private static function of(string $action, Article $article, ?\DateTimeImmutable $publishedAt, Actor $actor, \DateTimeImmutable $at): self
    {
        $content = $article->content();
        $payload = ['slug' => $content->slug->value, 'title' => $content->title];
        if ($publishedAt instanceof \DateTimeImmutable) {
            $payload['publishedAt'] = $publishedAt->format(\DATE_ATOM);
        }

        return new self($action, $article->id(), $payload, $actor, $at);
    }
}
