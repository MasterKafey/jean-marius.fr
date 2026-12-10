<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\CategoryNotFound;
use App\Blog\Domain\CategoryRepository;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Forbidden;
use Psr\Clock\ClockInterface;

final readonly class DeleteCategoryHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    /**
     * Les droits d'abord (réservé à Jean), puis l'usage : une catégorie
     * utilisée par un article, en ligne ou dans une révision en attente, reste.
     *
     * @throws CategoryNotFound
     * @throws Forbidden
     * @throws InvalidArticle   « Cette catégorie contient des articles. »
     */
    public function __invoke(DeleteCategory $command): void
    {
        $category = $this->categories->get($command->categoryId);
        $category->markDeleted($command->actor, $this->clock->now());
        if ($this->categories->hasArticles($category->id())) {
            throw InvalidArticle::because('name', 'Cette catégorie contient des articles.');
        }

        $this->categories->remove($category);
        $this->events->publish(...$category->pullEvents());
    }
}
