<?php

declare(strict_types=1);

namespace App\Blog\Domain;

interface CategoryRepository
{
    /**
     * @throws CategoryNotFound
     */
    public function get(string $id): Category;

    public function findBySlug(string $slug): ?Category;

    /** @return list<Category> */
    public function all(): array;

    /**
     * @throws InvalidArticle « Cette catégorie existe déjà. » (slug déjà pris, course comprise)
     */
    public function save(Category $category): void;

    /**
     * @throws InvalidArticle « Cette catégorie contient des articles. » (un article y a été classé entre-temps)
     */
    public function remove(Category $category): void;

    /** Nombre d'articles visibles à $now dans la catégorie. */
    public function countVisibleArticles(string $categoryId, \DateTimeImmutable $now): int;

    /**
     * Nombre d'articles visibles à $now par catégorie, en une requête. Une
     * catégorie sans article visible n'y figure pas.
     *
     * @return array<string, int>
     */
    public function visibleCounts(\DateTimeImmutable $now): array;

    /** Vrai si au moins un article, quel que soit son statut, utilise la catégorie. */
    public function hasArticles(string $categoryId): bool;

    /**
     * Nombre d'articles qui utilisent chaque catégorie, tout statut, par le
     * contenu en ligne ou par la révision en attente (chaque article compte
     * une fois) : la même règle que hasArticles. Une catégorie inutilisée
     * n'y figure pas.
     *
     * @return array<string, int>
     */
    public function articleCounts(): array;
}
