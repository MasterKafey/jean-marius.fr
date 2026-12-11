<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

final readonly class CaseStudyPendingRevisionView
{
    /**
     * @param list<string> $changedFields champs qui diffèrent du contenu en ligne, par ordre alphabétique
     */
    public function __construct(
        public CaseStudyContentView $content,
        public string $authorRole,
        public string $createdAt,
        public array $changedFields,
    ) {}
}
