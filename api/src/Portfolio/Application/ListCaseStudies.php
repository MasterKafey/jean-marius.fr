<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyRepository;
use App\Shared\Domain\Publication\PublicationStatus;

/**
 * Liste des études de cas de l'administration, de la plus récente à la plus ancienne.
 */
final readonly class ListCaseStudies
{
    public function __construct(
        private CaseStudyRepository $caseStudies,
        private CaseStudyViews $views,
    ) {}

    /**
     * @return list<CaseStudyAdminSummary>
     */
    public function __invoke(?PublicationStatus $status): array
    {
        return array_map($this->views->summary(...), $this->caseStudies->findForAdmin($status));
    }
}
