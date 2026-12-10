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

    public function save(Category $category): void;

    public function remove(Category $category): void;

    /** Nombre d'articles visibles à $now dans la catégorie. */
    public function countVisibleArticles(string $categoryId, \DateTimeImmutable $now): int;

    /** Vrai si au moins un article, quel que soit son statut, utilise la catégorie. */
    public function hasArticles(string $categoryId): bool;
}
