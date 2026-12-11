<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure;

use App\Pages\Domain\PageRepository;
use App\Portfolio\Application\CaseStudyUsage;

/**
 * Adaptateur du port CaseStudyUsage du module Portfolio : une page cite
 * l'étude de cas dans son contenu en ligne ou sa révision en attente.
 */
final readonly class PortfolioCaseStudyUsage implements CaseStudyUsage
{
    public function __construct(private PageRepository $pages) {}

    #[\Override]
    public function isUsed(string $caseStudyId): bool
    {
        return [] !== $this->pages->pagesUsingCaseStudy($caseStudyId);
    }
}
