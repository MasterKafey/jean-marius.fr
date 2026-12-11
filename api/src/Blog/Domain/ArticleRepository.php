<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\Slug;

interface ArticleRepository
{
    /**
     * @throws ArticleNotFound
     */
    public function get(string $id): Article;

    public function save(Article $article): void;

    /**
     * Supprime l'article seulement s'il est encore à la version chargée.
     *
     * @throws StaleVersion
     */
    public function remove(Article $article): void;

    /** Vrai si un autre article (hors $exceptArticleId) utilise ce slug, courant ou ancien. */
    public function slugTaken(Slug $slug, ?string $exceptArticleId): bool;

    /**
     * Articles publiés et déjà visibles, du plus récent au plus ancien (publishedAt).
     *
     * @return array{items: list<Article>, total: int}
     */
    public function findVisible(\DateTimeImmutable $now, ?string $categoryId, int $page, int $pageSize): array;

    /** Article visible à $now dont le slug courant ou un ancien slug correspond. */
    public function findVisibleBySlug(string $slug, \DateTimeImmutable $now): ?Article;

    /**
     * @return list<Article>
     */
    public function findForAdmin(?PublicationStatus $status): array;
}
