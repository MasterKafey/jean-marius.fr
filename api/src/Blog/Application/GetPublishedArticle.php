<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\ArticleRepository;
use App\Shared\Domain\InvalidSlug;
use App\Shared\Domain\Slug;
use Psr\Clock\ClockInterface;

/**
 * Un article visible, par son slug courant ou un ancien slug. Le slug de la
 * vue est toujours le slug courant.
 */
final readonly class GetPublishedArticle
{
    public function __construct(
        private ArticleRepository $articles,
        private PublicArticleViews $views,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws ArticleNotFound article absent, non visible ou slug invalide (sans requête en base)
     */
    public function __invoke(string $slug): PublicArticleView
    {
        try {
            $valid = Slug::fromString($slug)->value;
        } catch (InvalidSlug) {
            throw ArticleNotFound::withId($slug);
        }

        $article = $this->articles->findVisibleBySlug($valid, $this->clock->now()) ?? throw ArticleNotFound::withId($slug);

        return $this->views->view($article);
    }
}
