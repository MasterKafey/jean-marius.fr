<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\Forbidden;

final readonly class UnpublishArticleHandler
{
    public function __construct(
        private ArticleWrites $writes,
        private ArticleViews $views,
    ) {}

    /**
     * @throws ArticleNotFound
     * @throws StaleVersion
     * @throws Forbidden       réservé à Jean
     * @throws InvalidArticle  article pas publié
     */
    public function __invoke(UnpublishArticle $command): ArticleAdminView
    {
        $article = $this->writes->load($command->articleId, $command->version);
        $article->unpublish($command->actor, $this->writes->now());
        $this->writes->commit($article);

        return $this->views->view($article);
    }
}
