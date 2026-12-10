<?php

declare(strict_types=1);

namespace App\Blog\Application;

final readonly class PendingRevisionView
{
    /**
     * @param list<string> $changedFields champs qui diffèrent du contenu en ligne, par ordre alphabétique
     */
    public function __construct(
        public ArticleContentView $content,
        public string $authorRole,
        public string $createdAt,
        public array $changedFields,
    ) {}
}
