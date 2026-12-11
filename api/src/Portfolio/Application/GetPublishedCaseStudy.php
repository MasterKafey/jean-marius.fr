<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\CaseStudyRepository;
use App\Shared\Domain\InvalidSlug;
use App\Shared\Domain\Slug;
use Psr\Clock\ClockInterface;

/**
 * Une étude de cas visible, par son slug courant ou un ancien slug. Le slug
 * de la vue est toujours le slug courant.
 */
final readonly class GetPublishedCaseStudy
{
    public function __construct(
        private CaseStudyRepository $caseStudies,
        private PublicCaseStudyViews $views,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws CaseStudyNotFound étude absente, non visible ou slug invalide (sans requête en base)
     */
    public function __invoke(string $slug): PublicCaseStudyView
    {
        try {
            $valid = Slug::fromString($slug)->value;
        } catch (InvalidSlug) {
            throw CaseStudyNotFound::withId($slug);
        }

        $caseStudy = $this->caseStudies->findVisibleBySlug($valid, $this->clock->now()) ?? throw CaseStudyNotFound::withId($slug);

        return $this->views->view($caseStudy);
    }
}
