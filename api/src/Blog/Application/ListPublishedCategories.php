<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryRepository;
use Psr\Clock\ClockInterface;

/**
 * Catégories qui ont au moins un article visible, par ordre alphabétique
 * français, avec ce nombre d'articles visibles.
 */
final readonly class ListPublishedCategories
{
    public function __construct(
        private CategoryRepository $categories,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<PublicCategoryView>
     */
    public function __invoke(): array
    {
        $counts = $this->categories->visibleCounts($this->clock->now());
        $views = [];
        foreach ($this->categories->all() as $category) {
            if (($counts[$category->id()] ?? 0) > 0) {
                $views[] = $this->view($category, $counts[$category->id()]);
            }
        }

        $collator = new \Collator('fr_FR');
        usort($views, static fn(PublicCategoryView $a, PublicCategoryView $b): int => (int) $collator->compare($a->name, $b->name));

        return $views;
    }

    private function view(Category $category, int $count): PublicCategoryView
    {
        return new PublicCategoryView($category->slug()->value, $category->name(), $count);
    }
}
