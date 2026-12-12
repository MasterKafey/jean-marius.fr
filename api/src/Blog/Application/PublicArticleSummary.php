<?php

declare(strict_types=1);

namespace App\Blog\Application;

/**
 * Article dans la liste publique : jamais d'identifiant, de version, de
 * statut, de révision en attente, d'ancien slug ni d'auteur.
 */
final readonly class PublicArticleSummary
{
    public function __construct(
        public string $slug,
        public string $title,
        public string $description,
        public PublicCategoryRef $category,
        public ?PublicCover $cover,
        public string $publishedAt,
        public string $updatedAt,
    ) {}
}
