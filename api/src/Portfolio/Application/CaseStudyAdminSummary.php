<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

/**
 * Ligne de la liste des études de cas de l'administration.
 */
final readonly class CaseStudyAdminSummary
{
    public function __construct(
        public string $id,
        public string $status,
        public bool $scheduled,
        public string $title,
        public string $slug,
        public ?string $publishedAt,
        public string $updatedAt,
        public bool $hasPendingRevision,
    ) {}
}
