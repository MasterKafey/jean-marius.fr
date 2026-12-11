<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleContent;
use App\Shared\Application\MediaCatalog;
use App\Shared\Application\ParisDate;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Revision\PendingRevision;
use Psr\Clock\ClockInterface;

/**
 * Construit les vues d'administration d'un article.
 */
final readonly class ArticleViews
{
    public function __construct(
        private MediaCatalog $media,
        private ClockInterface $clock,
    ) {}

    public function view(Article $article): ArticleAdminView
    {
        $revision = $article->pendingRevision();

        return new ArticleAdminView(
            id: $article->id(),
            status: $article->status()->value,
            scheduled: $this->isScheduled($article),
            version: $article->version(),
            content: $this->content($article->content()),
            pendingRevision: $revision instanceof PendingRevision ? new PendingRevisionView(
                $this->content($revision->content),
                $revision->authorRole->value,
                ParisDate::format($revision->createdAt),
                $article->content()->changedFields($revision->content),
            ) : null,
            publishedAt: ParisDate::formatNullable($article->publishedAt()),
            formerSlugs: $article->formerSlugs(),
            createdAt: ParisDate::format($article->createdAt()),
            updatedAt: ParisDate::format($article->updatedAt()),
        );
    }

    public function summary(Article $article): ArticleAdminSummary
    {
        return new ArticleAdminSummary(
            id: $article->id(),
            status: $article->status()->value,
            scheduled: $this->isScheduled($article),
            title: $article->content()->title,
            slug: $article->content()->slug->value,
            publishedAt: ParisDate::formatNullable($article->publishedAt()),
            updatedAt: ParisDate::format($article->updatedAt()),
            hasPendingRevision: $article->pendingRevision() instanceof PendingRevision,
        );
    }

    /**
     * Publié avec une date future : « Programmé », pas encore visible.
     */
    private function isScheduled(Article $article): bool
    {
        return PublicationStatus::Published === $article->status() && !$article->isVisibleAt($this->clock->now());
    }

    private function content(ArticleContent $content): ArticleContentView
    {
        return new ArticleContentView(
            title: $content->title,
            seoTitle: $content->seoTitle,
            slug: $content->slug->value,
            description: $content->description,
            body: $content->body,
            categoryId: $content->categoryId,
            coverMediaId: $content->coverMediaId,
            coverAlt: $content->coverAlt,
            coverUrl: null === $content->coverMediaId ? null : $this->media->publicUrl($content->coverMediaId),
        );
    }
}
