<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class DeleteCaseStudyHandler
{
    public const string USED_BY_A_PAGE = 'Cette étude de cas est utilisée sur une page.';

    public function __construct(
        private CaseStudyWrites $writes,
        private CaseStudyUsage $usage,
    ) {}

    /**
     * Les droits et le statut d'abord (le domaine), puis l'usage : une étude
     * de cas citée par une page, en ligne ou dans une révision en attente,
     * reste. La version est vérifiée au chargement puis par la suppression
     * elle-même (DELETE … WHERE version = ?) : une modification concurrente gagne.
     *
     * @throws CaseStudyNotFound
     * @throws StaleVersion
     * @throws Forbidden         réservé à Jean
     * @throws InvalidCaseStudy  étude de cas encore publiée, ou citée par une page
     */
    public function __invoke(DeleteCaseStudy $command): void
    {
        $caseStudy = $this->writes->load($command->caseStudyId, $command->version);
        $caseStudy->markDeleted($command->actor, $this->writes->now());
        if ($this->usage->isUsed($caseStudy->id())) {
            throw InvalidCaseStudy::because('id', self::USED_BY_A_PAGE);
        }

        $this->writes->delete($caseStudy);
    }
}
