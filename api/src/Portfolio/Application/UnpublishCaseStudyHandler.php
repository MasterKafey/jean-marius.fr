<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class UnpublishCaseStudyHandler
{
    public function __construct(
        private CaseStudyWrites $writes,
        private CaseStudyViews $views,
    ) {}

    /**
     * @throws CaseStudyNotFound
     * @throws StaleVersion
     * @throws Forbidden         réservé à Jean
     * @throws InvalidCaseStudy  étude de cas pas publiée
     */
    public function __invoke(UnpublishCaseStudy $command): CaseStudyAdminView
    {
        $caseStudy = $this->writes->load($command->caseStudyId, $command->version);
        $caseStudy->unpublish($command->actor, $this->writes->now());
        $this->writes->commit($caseStudy);

        return $this->views->view($caseStudy);
    }
}
