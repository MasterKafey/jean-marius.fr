<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class EditCaseStudyHandler
{
    public function __construct(
        private CaseStudyWrites $writes,
        private CaseStudyReferences $references,
        private CaseStudyViews $views,
    ) {}

    /**
     * Le domaine décide si la modification s'applique au contenu en ligne ou
     * devient la révision en attente ; les règles hors agrégat portent sur
     * les champs modifiés, donc sur le contenu qui en résulte, en ligne comme
     * en révision. Toutes les violations sont réunies avant de refuser.
     *
     * @throws CaseStudyNotFound
     * @throws StaleVersion
     * @throws InvalidCaseStudy
     */
    public function __invoke(EditCaseStudy $command): EditCaseStudyResult
    {
        $caseStudy = $this->writes->load($command->caseStudyId, $command->version);
        // Les champs fournis ont la même valeur quelle que soit la base (en ligne ou révision).
        $withChanges = $caseStudy->content()->withChanges(array_diff_key($command->changes, ['slug' => true]));
        $violations = $this->references->violations($command->changes, $withChanges, $caseStudy->id());

        try {
            $outcome = $caseStudy->edit($command->changes, $command->version, $command->actor, $command->asRevision, $this->writes->now());
        } catch (InvalidCaseStudy $e) {
            throw InvalidCaseStudy::withViolations(array_values(array_unique([...$e->violations, ...$violations], \SORT_REGULAR)));
        }
        if ([] !== $violations) {
            throw InvalidCaseStudy::withViolations($violations);
        }

        // Un « sans effet » peut avoir retiré la révision : commit n'écrit que s'il y a des événements.
        $this->writes->commit($caseStudy);

        return new EditCaseStudyResult($outcome->value, $this->views->view($caseStudy));
    }
}
