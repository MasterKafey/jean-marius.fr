<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\Category;

final readonly class CategoryView
{
    /**
     * @param int $articleCount articles de la catégorie, tout statut (vue d'administration)
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $slug,
        public int $articleCount,
    ) {}

    public static function from(Category $category, int $articleCount): self
    {
        return new self($category->id(), $category->name(), $category->slug()->value, $articleCount);
    }
}
