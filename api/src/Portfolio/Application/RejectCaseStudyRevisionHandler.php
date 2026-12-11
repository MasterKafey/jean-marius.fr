<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class RejectCaseStudyRevisionHandler
{
    public function __construct(
        private CaseStudyWrites $writes,
        private CaseStudyViews $views,
    ) {}

    /**
     * @throws CaseStudyNotFound
     * @throws StaleVersion      Jean rejette la révision qu'il a vue
     * @throws Forbidden         réservé à Jean
     * @throws InvalidCaseStudy  aucune révision en attente
     */
    public function __invoke(RejectCaseStudyRevision $command): CaseStudyAdminView
    {
        $caseStudy = $this->writes->load($command->caseStudyId, $command->version);
        $caseStudy->rejectRevision($command->version, $command->actor, $this->writes->now());
        $this->writes->commit($caseStudy);

        return $this->views->view($caseStudy);
    }
}
