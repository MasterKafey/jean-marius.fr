<?php

declare(strict_types=1);

namespace App\Blog\Application;

/**
 * Contenu d'un article (en ligne ou révision), avec l'URL publique de la couverture.
 */
final readonly class ArticleContentView
{
    public function __construct(
        public string $title,
        public ?string $seoTitle,
        public string $slug,
        public string $description,
        public string $body,
        public ?string $categoryId,
        public ?string $coverMediaId,
        public ?string $coverAlt,
        public ?string $coverUrl,
    ) {}
}
