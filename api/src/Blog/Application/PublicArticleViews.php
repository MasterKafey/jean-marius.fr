<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\Article;
use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryRepository;
use App\Shared\Application\MediaCatalog;
use App\Shared\Application\ParisDate;

/**
 * Construit les vues publiques d'articles visibles : le contenu en ligne
 * seulement, jamais la révision en attente.
 */
final readonly class PublicArticleViews
{
    public function __construct(
        private MediaCatalog $media,
        private CategoryRepository $categories,
    ) {}

    /**
     * @param list<Article> $articles
     *
     * @return list<PublicArticleSummary>
     */
    public function summaries(array $articles): array
    {
        $names = $this->categoriesById();

        return array_map(fn(Article $article): PublicArticleSummary => $this->summary($article, $names), $articles);
    }

    public function view(Article $article): PublicArticleView
    {
        $content = $article->content();
        $summary = $this->summary($article, $this->categoriesById());

        return new PublicArticleView(
            slug: $summary->slug,
            title: $summary->title,
            description: $summary->description,
            category: $summary->category,
            cover: $summary->cover,
            publishedAt: $summary->publishedAt,
            updatedAt: $summary->updatedAt,
            seoTitle: $content->seoTitle,
            body: $content->body,
        );
    }

    /**
     * @param array<string, Category> $categories
     */
    private function summary(Article $article, array $categories): PublicArticleSummary
    {
        $content = $article->content();
        $publishedAt = $article->publishedAt();
        $category = null === $content->categoryId ? null : ($categories[$content->categoryId] ?? null);
        // Un article visible est publié, donc complet : date, catégorie et description existent.
        \assert($publishedAt instanceof \DateTimeImmutable && $category instanceof Category);

        return new PublicArticleSummary(
            slug: $content->slug->value,
            title: $content->title,
            description: $content->description,
            category: new PublicCategoryRef($category->slug()->value, $category->name()),
            cover: $this->cover($content->coverMediaId, $content->coverAlt),
            publishedAt: ParisDate::format($publishedAt),
            updatedAt: ParisDate::format($article->contentUpdatedAt()),
        );
    }

    private function cover(?string $mediaId, ?string $alt): ?PublicCover
    {
        $url = null === $mediaId ? null : $this->media->publicUrl($mediaId);

        return null === $url ? null : new PublicCover($url, $alt ?? '');
    }

    /**
     * @return array<string, Category>
     */
    private function categoriesById(): array
    {
        $byId = [];
        foreach ($this->categories->all() as $category) {
            $byId[$category->id()] = $category;
        }

        return $byId;
    }
}
