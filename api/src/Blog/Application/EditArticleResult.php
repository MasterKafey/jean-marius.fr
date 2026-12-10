<?php

declare(strict_types=1);

namespace App\Blog\Application;

final readonly class EditArticleResult
{
    /**
     * @param string $outcome applied, revision_saved ou unchanged (voir EditOutcome)
     */
    public function __construct(
        public string $outcome,
        public ArticleAdminView $article,
    ) {}
}
