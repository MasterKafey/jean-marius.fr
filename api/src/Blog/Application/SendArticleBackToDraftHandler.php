<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class SendArticleBackToDraftHandler
{
    public function __construct(
        private ArticleWrites $writes,
        private ArticleViews $views,
    ) {}

    /**
     * @throws ArticleNotFound
     * @throws StaleVersion
     * @throws InvalidArticle  article pas en relecture
     */
    public function __invoke(SendArticleBackToDraft $command): ArticleAdminView
    {
        $article = $this->writes->load($command->articleId, $command->version);
        $article->backToDraft($command->actor, $this->writes->now());
        $this->writes->commit($article);

        return $this->views->view($article);
    }
}
