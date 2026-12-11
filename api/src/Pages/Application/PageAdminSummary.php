<?php

declare(strict_types=1);

namespace App\Pages\Application;

/**
 * Ligne de la liste des pages de l'administration.
 */
final readonly class PageAdminSummary
{
    public function __construct(
        public string $key,
        public string $label,
        public string $updatedAt,
        public bool $hasPendingRevision,
    ) {}
}
