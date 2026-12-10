<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Shared\Domain\Actor;

final readonly class EditArticle
{
    /**
     * @param array<string, string|null> $changes    champs de contenu modifiés (voir ArticleContent::withChanges)
     * @param bool                       $asRevision Jean propose sa modification comme révision (article publié)
     */
    public function __construct(
        public string $articleId,
        public int $version,
        public array $changes,
        public bool $asRevision,
        public Actor $actor,
    ) {}
}
