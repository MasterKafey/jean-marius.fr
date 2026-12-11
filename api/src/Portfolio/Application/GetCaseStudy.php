<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\CaseStudyRepository;

final readonly class GetCaseStudy
{
    public function __construct(
        private CaseStudyRepository $caseStudies,
        private CaseStudyViews $views,
    ) {}

    /**
     * @throws CaseStudyNotFound
     */
    public function __invoke(string $id): CaseStudyAdminView
    {
        return $this->views->view($this->caseStudies->get($id));
    }
}
