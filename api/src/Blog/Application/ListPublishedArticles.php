<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleRepository;
use App\Blog\Domain\CategoryNotFound;
use App\Blog\Domain\CategoryRepository;
use Psr\Clock\ClockInterface;

/**
 * Articles visibles à l'instant de la requête, du plus récent au plus ancien.
 */
final readonly class ListPublishedArticles
{
    public const int PAGE_SIZE = 10;

    public function __construct(
        private ArticleRepository $articles,
        private CategoryRepository $categories,
        private PublicArticleViews $views,
        private ClockInterface $clock,
    ) {}

    /**
     * @param int<1, max> $page
     *
     * @throws CategoryNotFound si $categorySlug ne désigne aucune catégorie
     */
    public function __invoke(int $page, ?string $categorySlug): PublicArticlePage
    {
        $categoryId = null;
        if (null !== $categorySlug) {
            $category = $this->categories->findBySlug($categorySlug) ?? throw CategoryNotFound::withId($categorySlug);
            $categoryId = $category->id();
        }

        $result = $this->articles->findVisible($this->clock->now(), $categoryId, $page, self::PAGE_SIZE);

        return new PublicArticlePage($this->views->summaries($result['items']), $page, self::PAGE_SIZE, $result['total']);
    }
}
