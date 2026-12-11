<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\Forbidden;

final readonly class DeleteArticleHandler
{
    public function __construct(private ArticleWrites $writes) {}

    /**
     * La version est vérifiée au chargement puis par la suppression elle-même
     * (DELETE … WHERE version = ?) : une modification concurrente gagne.
     *
     * @throws ArticleNotFound
     * @throws StaleVersion
     * @throws Forbidden       réservé à Jean
     * @throws InvalidArticle  article encore publié
     */
    public function __invoke(DeleteArticle $command): void
    {
        $article = $this->writes->load($command->articleId, $command->version);
        $article->markDeleted($command->actor, $this->writes->now());
        $this->writes->delete($article);
    }
}
