<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyContent;
use App\Portfolio\Domain\Figure;
use App\Shared\Application\MediaCatalog;
use App\Shared\Application\ParisDate;
use App\Shared\Domain\Link;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Revision\PendingRevision;
use Psr\Clock\ClockInterface;

/**
 * Construit les vues d'administration d'une étude de cas.
 */
final readonly class CaseStudyViews
{
    public function __construct(
        private MediaCatalog $media,
        private ClockInterface $clock,
    ) {}

    public function view(CaseStudy $caseStudy): CaseStudyAdminView
    {
        $revision = $caseStudy->pendingRevision();

        return new CaseStudyAdminView(
            id: $caseStudy->id(),
            status: $caseStudy->status()->value,
            scheduled: $this->isScheduled($caseStudy),
            version: $caseStudy->version(),
            content: $this->content($caseStudy->content()),
            pendingRevision: $revision instanceof PendingRevision ? new CaseStudyPendingRevisionView(
                $this->content($revision->content),
                $revision->authorRole->value,
                ParisDate::format($revision->createdAt),
                $caseStudy->content()->changedFields($revision->content),
            ) : null,
            publishedAt: ParisDate::formatNullable($caseStudy->publishedAt()),
            formerSlugs: $caseStudy->formerSlugs(),
            createdAt: ParisDate::format($caseStudy->createdAt()),
            updatedAt: ParisDate::format($caseStudy->updatedAt()),
        );
    }

    public function summary(CaseStudy $caseStudy): CaseStudyAdminSummary
    {
        return new CaseStudyAdminSummary(
            id: $caseStudy->id(),
            status: $caseStudy->status()->value,
            scheduled: $this->isScheduled($caseStudy),
            title: $caseStudy->content()->title,
            slug: $caseStudy->content()->slug->value,
            publishedAt: ParisDate::formatNullable($caseStudy->publishedAt()),
            updatedAt: ParisDate::format($caseStudy->updatedAt()),
            hasPendingRevision: $caseStudy->pendingRevision() instanceof PendingRevision,
        );
    }

    /**
     * Publiée avec une date future : « Programmé », pas encore visible.
     */
    private function isScheduled(CaseStudy $caseStudy): bool
    {
        return PublicationStatus::Published === $caseStudy->status() && !$caseStudy->isVisibleAt($this->clock->now());
    }

    private function content(CaseStudyContent $content): CaseStudyContentView
    {
        return new CaseStudyContentView(
            title: $content->title,
            seoTitle: $content->seoTitle,
            slug: $content->slug->value,
            description: $content->description,
            client: $content->client,
            period: $content->period,
            role: $content->role,
            summary: $content->summary,
            body: $content->body,
            stack: $content->stack,
            figures: array_map(static fn(Figure $figure): array => $figure->toArray(), $content->figures),
            coverMediaId: $content->coverMediaId,
            coverAlt: $content->coverAlt,
            coverUrl: null === $content->coverMediaId ? null : $this->media->publicUrl($content->coverMediaId),
            links: array_map(static fn(Link $link): array => $link->toArray(), $content->links),
        );
    }
}
