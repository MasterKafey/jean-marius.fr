<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class ApproveCaseStudyRevisionHandler
{
    public function __construct(
        private CaseStudyWrites $writes,
        private CaseStudyViews $views,
    ) {}

    /**
     * @throws CaseStudyNotFound
     * @throws StaleVersion      Jean valide la révision qu'il a vue, pas une plus récente
     * @throws Forbidden         réservé à Jean
     * @throws InvalidCaseStudy  aucune révision, ou révision invalide
     */
    public function __invoke(ApproveCaseStudyRevision $command): CaseStudyAdminView
    {
        $caseStudy = $this->writes->load($command->caseStudyId, $command->version);
        $caseStudy->approveRevision($command->version, $command->actor, $this->writes->now());
        $this->writes->commit($caseStudy);

        return $this->views->view($caseStudy);
    }
}
