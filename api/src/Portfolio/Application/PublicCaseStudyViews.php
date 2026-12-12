<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\Figure;
use App\Shared\Application\MediaCatalog;
use App\Shared\Application\ParisDate;
use App\Shared\Domain\Link;

/**
 * Construit les vues publiques d'études de cas visibles : le contenu en ligne
 * seulement, jamais la révision en attente.
 */
final readonly class PublicCaseStudyViews
{
    public function __construct(private MediaCatalog $media) {}

    public function summary(CaseStudy $caseStudy): PublicCaseStudySummaryView
    {
        $content = $caseStudy->content();
        $publishedAt = $caseStudy->publishedAt();
        // Une étude de cas visible est publiée : sa date existe.
        \assert($publishedAt instanceof \DateTimeImmutable);

        return new PublicCaseStudySummaryView(
            slug: $content->slug->value,
            title: $content->title,
            summary: $content->summary,
            client: $content->client,
            period: $content->period,
            role: $content->role,
            stack: $content->stack,
            cover: $this->cover($content->coverMediaId, $content->coverAlt),
            publishedAt: ParisDate::format($publishedAt),
            updatedAt: ParisDate::format($caseStudy->contentUpdatedAt()),
        );
    }

    public function view(CaseStudy $caseStudy): PublicCaseStudyView
    {
        $content = $caseStudy->content();
        $summary = $this->summary($caseStudy);

        return new PublicCaseStudyView(
            slug: $summary->slug,
            title: $summary->title,
            summary: $summary->summary,
            client: $summary->client,
            period: $summary->period,
            role: $summary->role,
            stack: $summary->stack,
            cover: $summary->cover,
            publishedAt: $summary->publishedAt,
            updatedAt: $summary->updatedAt,
            seoTitle: $content->seoTitle,
            description: $content->description,
            body: $content->body,
            figures: array_map(static fn(Figure $figure): array => $figure->toArray(), $content->figures),
            links: array_map(static fn(Link $link): array => $link->toArray(), $content->links),
        );
    }

    /**
     * @return array{url: string, alt: string}|null
     */
    private function cover(?string $mediaId, ?string $alt): ?array
    {
        $url = null === $mediaId ? null : $this->media->publicUrl($mediaId);

        return null === $url ? null : ['url' => $url, 'alt' => $alt ?? ''];
    }
}
