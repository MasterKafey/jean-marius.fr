<?php

declare(strict_types=1);

namespace App\Pages\Application;

/**
 * Page vue par l'administration : contenu en ligne et révision en attente.
 */
final readonly class PageAdminView
{
    public function __construct(
        public string $key,
        public string $label,
        public int $version,
        public PageContentView $content,
        public ?PagePendingRevisionView $pendingRevision,
        public string $updatedAt,
    ) {}
}
