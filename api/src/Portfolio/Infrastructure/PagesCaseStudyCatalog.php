<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure;

use App\Pages\Application\CaseStudyCatalog;
use App\Pages\Application\PublicCaseStudySummary;
use App\Portfolio\Domain\CaseStudyContent;
use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\CaseStudyRepository;
use App\Portfolio\Domain\Figure;
use App\Shared\Application\MediaCatalog;

/**
 * Adaptateur du port CaseStudyCatalog du module Pages : existence (tout
 * statut) pour l'administration, résumé du contenu en ligne pour le site.
 */
final readonly class PagesCaseStudyCatalog implements CaseStudyCatalog
{
    public function __construct(private CaseStudyRepository $caseStudies, private MediaCatalog $media) {}

    #[\Override]
    public function exists(string $id): bool
    {
        try {
            $this->caseStudies->get($id);

            return true;
        } catch (CaseStudyNotFound) {
            return false;
        }
    }

    #[\Override]
    public function visibleSummary(string $id, \DateTimeImmutable $now): ?PublicCaseStudySummary
    {
        $content = $this->caseStudies->findVisibleById($id, $now)?->content();
        if (!$content instanceof CaseStudyContent) {
            return null;
        }

        return new PublicCaseStudySummary(
            $content->slug->value,
            $content->title,
            $content->summary,
            array_map(static fn(Figure $figure): array => $figure->toArray(), $content->figures),
            $this->cover($content),
        );
    }

    /**
     * @return array{url: string, alt: string}|null
     */
    private function cover(CaseStudyContent $content): ?array
    {
        if (null === $content->coverMediaId) {
            return null;
        }
        $url = $this->media->publicUrl($content->coverMediaId);

        return null === $url ? null : ['url' => $url, 'alt' => $content->coverAlt ?? ''];
    }
}
