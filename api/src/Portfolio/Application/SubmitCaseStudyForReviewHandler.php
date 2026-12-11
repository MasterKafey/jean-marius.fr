<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class SubmitCaseStudyForReviewHandler
{
    public function __construct(
        private CaseStudyWrites $writes,
        private CaseStudyViews $views,
    ) {}

    /**
     * @throws CaseStudyNotFound
     * @throws StaleVersion
     * @throws InvalidCaseStudy  étude de cas incomplète ou pas en brouillon
     */
    public function __invoke(SubmitCaseStudyForReview $command): CaseStudyAdminView
    {
        $caseStudy = $this->writes->load($command->caseStudyId, $command->version);
        $caseStudy->submitForReview($command->actor, $this->writes->now());
        $this->writes->commit($caseStudy);

        return $this->views->view($caseStudy);
    }
}
