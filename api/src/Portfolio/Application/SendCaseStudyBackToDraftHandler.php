<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class SendCaseStudyBackToDraftHandler
{
    public function __construct(
        private CaseStudyWrites $writes,
        private CaseStudyViews $views,
    ) {}

    /**
     * @throws CaseStudyNotFound
     * @throws StaleVersion
     * @throws InvalidCaseStudy  étude de cas pas en relecture
     */
    public function __invoke(SendCaseStudyBackToDraft $command): CaseStudyAdminView
    {
        $caseStudy = $this->writes->load($command->caseStudyId, $command->version);
        $caseStudy->backToDraft($command->actor, $this->writes->now());
        $this->writes->commit($caseStudy);

        return $this->views->view($caseStudy);
    }
}
