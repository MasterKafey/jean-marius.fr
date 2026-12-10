<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

/**
 * Un seul type pour tous les événements du cycle de vie : ils ne diffèrent que
 * par l'action et la date de publication. Un constructeur nommé par action.
 */
final readonly class ArticleEvent implements AuditableEvent
{
    private function __construct(
        private string $action,
        private string $articleId,
        private string $slug,
        private string $title,
        private ?\DateTimeImmutable $publishedAt,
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
        $payload = ['slug' => $this->slug, 'title' => $this->title];
        if ($this->publishedAt instanceof \DateTimeImmutable) {
            $payload['publishedAt'] = $this->publishedAt->format(\DATE_ATOM);
        }

        return $payload;
    }

    private static function of(string $action, Article $article, ?\DateTimeImmutable $publishedAt, Actor $actor, \DateTimeImmutable $at): self
    {
        $content = $article->content();

        return new self($action, $article->id(), $content->slug->value, $content->title, $publishedAt, $actor, $at);
    }
}
