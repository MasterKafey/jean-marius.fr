<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Shared\Domain\Actor;

final readonly class CreateArticle
{
    /**
     * @param array<string, string|null> $fields champs de contenu fournis (voir ArticleContent) ; sans "slug", il est déduit du titre
     */
    public function __construct(
        public array $fields,
        public Actor $actor,
    ) {}
}
