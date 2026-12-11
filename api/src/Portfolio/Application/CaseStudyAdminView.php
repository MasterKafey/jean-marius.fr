<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

/**
 * Étude de cas vue par l'administration : contenu en ligne, révision en attente et cycle de vie.
 */
final readonly class CaseStudyAdminView
{
    /**
     * @param list<string> $formerSlugs
     */
    public function __construct(
        public string $id,
        public string $status,
        public bool $scheduled,
        public int $version,
        public CaseStudyContentView $content,
        public ?CaseStudyPendingRevisionView $pendingRevision,
        public ?string $publishedAt,
        public array $formerSlugs,
        public string $createdAt,
        public string $updatedAt,
    ) {}
}
