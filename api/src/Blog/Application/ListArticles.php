<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleRepository;
use App\Shared\Domain\Publication\PublicationStatus;

/**
 * Liste des articles de l'administration, du plus récent au plus ancien.
 */
final readonly class ListArticles
{
    public function __construct(
        private ArticleRepository $articles,
        private ArticleViews $views,
    ) {}

    /**
     * @return list<ArticleAdminSummary>
     */
    public function __invoke(?PublicationStatus $status): array
    {
        return array_map($this->views->summary(...), $this->articles->findForAdmin($status));
    }
}
