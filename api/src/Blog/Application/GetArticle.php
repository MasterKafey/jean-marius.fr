<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\ArticleRepository;

final readonly class GetArticle
{
    public function __construct(
        private ArticleRepository $articles,
        private ArticleViews $views,
    ) {}

    /**
     * @throws ArticleNotFound
     */
    public function __invoke(string $id): ArticleAdminView
    {
        return $this->views->view($this->articles->get($id));
    }
}
