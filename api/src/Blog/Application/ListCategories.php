<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryRepository;

/**
 * Catégories par ordre alphabétique, avec le nombre de leurs articles (tout statut).
 */
final readonly class ListCategories
{
    public function __construct(private CategoryRepository $categories) {}

    /**
     * @return list<CategoryView>
     */
    public function __invoke(): array
    {
        $counts = $this->categories->articleCounts();

        return array_map(
            static fn(Category $category): CategoryView => CategoryView::from($category, $counts[$category->id()] ?? 0),
            $this->categories->all(),
        );
    }
}
