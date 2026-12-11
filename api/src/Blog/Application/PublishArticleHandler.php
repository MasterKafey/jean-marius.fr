<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\Forbidden;

final readonly class PublishArticleHandler
{
    public function __construct(
        private ArticleWrites $writes,
        private AgentPublishingPolicy $policy,
        private ArticleViews $views,
    ) {}

    /**
     * @throws ArticleNotFound
     * @throws StaleVersion
     * @throws Forbidden       agent sans le réglage, ou republication par l'agent
     * @throws InvalidArticle  article incomplet ou déjà publié
     */
    public function __invoke(PublishArticle $command): ArticleAdminView
    {
        $article = $this->writes->load($command->articleId, $command->version);
        $article->publish($command->actor, $this->policy->agentCanPublish(), $command->publishedAt, $this->writes->now());
        $this->writes->commit($article);

        return $this->views->view($article);
    }
}
