<?php

declare(strict_types=1);

namespace App\Blog\Domain;

interface CategoryRepository
{
    public function find(string $id): ?Category;

    /** @return list<Category> */
    public function all(): array;

    public function save(Category $category): void;

    public function remove(Category $category): void;
}
