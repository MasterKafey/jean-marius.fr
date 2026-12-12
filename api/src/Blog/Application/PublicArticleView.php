<?php

declare(strict_types=1);

namespace App\Blog\Application;

/**
 * Article public complet : le résumé, le titre SEO et le corps Markdown.
 */
final readonly class PublicArticleView
{
    public function __construct(
        public string $slug,
        public string $title,
        public string $description,
        public PublicCategoryRef $category,
        public ?PublicCover $cover,
        public string $publishedAt,
        public string $updatedAt,
        public ?string $seoTitle,
        public string $body,
    ) {}
}
