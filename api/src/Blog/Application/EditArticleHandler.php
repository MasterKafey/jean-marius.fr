<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class EditArticleHandler
{
    public function __construct(
        private ArticleWrites $writes,
        private ContentReferences $references,
        private ArticleViews $views,
    ) {}

    /**
     * Le domaine décide si la modification s'applique au contenu en ligne ou
     * devient la révision en attente ; les règles hors agrégat (slug libre,
     * catégorie et image existantes) portent sur les champs modifiés, donc
     * sur le contenu qui en résulte, en ligne comme en révision. Toutes les
     * violations sont réunies avant de refuser.
     *
     * @throws ArticleNotFound
     * @throws StaleVersion
     * @throws InvalidArticle
     */
    public function __invoke(EditArticle $command): EditArticleResult
    {
        $article = $this->writes->load($command->articleId, $command->version);
        $violations = $this->references->violations($command->changes, $article->id());

        try {
            $outcome = $article->edit($command->changes, $command->version, $command->actor, $command->asRevision, $this->writes->now());
        } catch (InvalidArticle $e) {
            throw InvalidArticle::withViolations(array_values(array_unique([...$e->violations, ...$violations], \SORT_REGULAR)));
        }
        if ([] !== $violations) {
            throw InvalidArticle::withViolations($violations);
        }

        // Un « sans effet » peut avoir retiré la révision : commit n'écrit que s'il y a des événements.
        $this->writes->commit($article);

        return new EditArticleResult($outcome->value, $this->views->view($article));
    }
}
