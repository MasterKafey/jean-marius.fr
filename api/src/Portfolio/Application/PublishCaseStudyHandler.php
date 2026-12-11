<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class PublishCaseStudyHandler
{
    public function __construct(
        private CaseStudyWrites $writes,
        private AgentPublishingPolicy $policy,
        private CaseStudyViews $views,
    ) {}

    /**
     * @throws CaseStudyNotFound
     * @throws StaleVersion
     * @throws Forbidden         agent sans le réglage, ou republication par l'agent
     * @throws InvalidCaseStudy  étude de cas incomplète ou déjà publiée
     */
    public function __invoke(PublishCaseStudy $command): CaseStudyAdminView
    {
        $caseStudy = $this->writes->load($command->caseStudyId, $command->version);
        $caseStudy->publish($command->actor, $this->policy->agentCanPublish(), $command->publishedAt, $this->writes->now());
        $this->writes->commit($caseStudy);

        return $this->views->view($caseStudy);
    }
}
