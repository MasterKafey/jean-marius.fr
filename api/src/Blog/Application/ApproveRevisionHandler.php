<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\Forbidden;

final readonly class ApproveRevisionHandler
{
    public function __construct(
        private ArticleWrites $writes,
        private ArticleViews $views,
    ) {}

    /**
     * @throws ArticleNotFound
     * @throws StaleVersion    Jean valide la révision qu'il a vue, pas une plus récente
     * @throws Forbidden       réservé à Jean
     * @throws InvalidArticle  aucune révision, ou révision invalide
     */
    public function __invoke(ApproveRevision $command): ArticleAdminView
    {
        $article = $this->writes->load($command->articleId, $command->version);
        $article->approveRevision($command->version, $command->actor, $this->writes->now());
        $this->writes->commit($article);

        return $this->views->view($article);
    }
}
