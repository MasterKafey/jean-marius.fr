<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyRepository;
use Psr\Clock\ClockInterface;

/**
 * Études de cas visibles à l'instant de la requête, de la plus récente à la
 * plus ancienne.
 */
final readonly class ListPublishedCaseStudies
{
    public function __construct(
        private CaseStudyRepository $caseStudies,
        private PublicCaseStudyViews $views,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<PublicCaseStudySummaryView>
     */
    public function __invoke(): array
    {
        return array_map(
            $this->views->summary(...),
            $this->caseStudies->findVisible($this->clock->now()),
        );
    }
}
