<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryRepository;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\UuidV7;
use Psr\Clock\ClockInterface;

final readonly class CreateCategoryHandler
{
    public const string ALREADY_EXISTS = 'Cette catégorie existe déjà.';

    public function __construct(
        private CategoryRepository $categories,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws InvalidArticle nom invalide, ou même slug qu'une catégorie existante
     */
    public function __invoke(CreateCategory $command): CategoryView
    {
        $now = $this->clock->now();
        $category = Category::create(UuidV7::generate($now), $command->name, $command->actor, $now);
        if ($this->categories->findBySlug($category->slug()->value) instanceof Category) {
            throw InvalidArticle::because('name', self::ALREADY_EXISTS);
        }

        $this->categories->save($category);
        $this->events->publish(...$category->pullEvents());

        return CategoryView::from($category, 0);
    }
}
