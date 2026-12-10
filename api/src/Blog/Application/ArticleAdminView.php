<?php

declare(strict_types=1);

namespace App\Blog\Application;

/**
 * Article vu par l'administration : contenu en ligne, révision en attente et cycle de vie.
 */
final readonly class ArticleAdminView
{
    /**
     * @param list<string> $formerSlugs
     */
    public function __construct(
        public string $id,
        public string $status,
        public bool $scheduled,
        public int $version,
        public ArticleContentView $content,
        public ?PendingRevisionView $pendingRevision,
        public ?string $publishedAt,
        public array $formerSlugs,
        public string $createdAt,
        public string $updatedAt,
    ) {}
}
