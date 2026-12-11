<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class SubmitArticleForReviewHandler
{
    public function __construct(
        private ArticleWrites $writes,
        private ArticleViews $views,
    ) {}

    /**
     * @throws ArticleNotFound
     * @throws StaleVersion
     * @throws InvalidArticle  article incomplet ou pas en brouillon
     */
    public function __invoke(SubmitArticleForReview $command): ArticleAdminView
    {
        $article = $this->writes->load($command->articleId, $command->version);
        $article->submitForReview($command->actor, $this->writes->now());
        $this->writes->commit($article);

        return $this->views->view($article);
    }
}
