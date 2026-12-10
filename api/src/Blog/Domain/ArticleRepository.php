<?php

declare(strict_types=1);

namespace App\Blog\Domain;

interface ArticleRepository
{
    /**
     * @throws ArticleNotFound
     */
    public function get(string $id): Article;

    /** Cherche parmi les slugs courants et les anciens slugs. */
    public function findBySlug(string $slug): ?Article;

    /** Vrai si un autre article (hors $exceptArticleId) utilise ce slug, courant ou ancien. */
    public function slugTaken(Slug $slug, ?string $exceptArticleId = null): bool;

    public function countInCategory(string $categoryId): int;

    public function save(Article $article): void;

    public function remove(Article $article): void;
}
