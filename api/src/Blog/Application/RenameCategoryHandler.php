<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryNotFound;
use App\Blog\Domain\CategoryRepository;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\InvalidSlug;
use App\Shared\Domain\Slug;
use App\Shared\Application\EventPublisher;
use Psr\Clock\ClockInterface;

final readonly class RenameCategoryHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    /**
     * Le slug ne change pas (URLs stables). Le nouveau nom ne doit pas être
     * celui d'une autre catégorie : deux catégories homonymes seraient indiscernables.
     *
     * @throws CategoryNotFound
     * @throws InvalidArticle
     */
    public function __invoke(RenameCategory $command): CategoryView
    {
        $category = $this->categories->get($command->categoryId);
        $category->rename($command->name, $command->actor, $this->clock->now());
        if ($this->belongsToAnotherCategory($category)) {
            throw InvalidArticle::because('name', CreateCategoryHandler::ALREADY_EXISTS);
        }

        $this->categories->save($category);
        $this->events->publish(...$category->pullEvents());

        return CategoryView::from($category, $this->categories->articleCounts()[$category->id()] ?? 0);
    }

    private function belongsToAnotherCategory(Category $category): bool
    {
        try {
            $homonym = $this->categories->findBySlug(Slug::fromTitle($category->name())->value);
        } catch (InvalidSlug) {
            return false;
        }

        return $homonym instanceof Category && $homonym->id() !== $category->id();
    }
}
