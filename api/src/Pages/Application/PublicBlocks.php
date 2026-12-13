<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\Block\Block;
use App\Pages\Domain\Block\Blocks;
use App\Pages\Domain\Block\CaseStudyHighlight;
use App\Pages\Domain\Block\Hero;
use App\Pages\Domain\Block\References;
use App\Pages\Domain\Block\ReviewsSelection;
use App\Shared\Application\MediaCatalog;

/**
 * Blocs d'une page publique : la forme canonique des blocs, dont les
 * références (études de cas, avis, portrait) sont résolues à l'instant de la
 * requête. Une référence absente ou non visible ne casse jamais la page : la
 * mise en avant d'une étude invisible et le bloc d'avis vide sont omis, le
 * lien d'une référence et le portrait manquant valent null.
 *
 * Les textes Markdown et les liens sont renvoyés tels qu'enregistrés (validés
 * à l'écriture) ; le front les rend avec safeImageUrl et safeLinkUrl.
 *
 * @phpstan-import-type PublicFigure from PublicCaseStudySummary
 */
final readonly class PublicBlocks
{
    public function __construct(
        private CaseStudyCatalog $caseStudies,
        private SelectedReviews $reviews,
        private MediaCatalog $media,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function resolve(Blocks $blocks, \DateTimeImmutable $now): array
    {
        $public = [];
        foreach ($blocks->items as $block) {
            $resolved = $this->block($block, $now);
            if (null !== $resolved) {
                $public[] = $resolved;
            }
        }

        return $public;
    }

    /**
     * @return array<string, mixed>|null null si le bloc est omis
     */
    private function block(Block $block, \DateTimeImmutable $now): ?array
    {
        return match (true) {
            $block instanceof Hero => [...$block->toArray(), 'portrait' => $this->portrait($block->portrait)],
            $block instanceof CaseStudyHighlight => $this->highlight($block, $now),
            $block instanceof References => $this->references($block, $now),
            $block instanceof ReviewsSelection => $this->reviews($block),
            default => $block->toArray(),
        };
    }

    /**
     * @param array{mediaId: string, alt: string}|null $portrait
     *
     * @return array{url: string, alt: string}|null
     */
    private function portrait(?array $portrait): ?array
    {
        if (null === $portrait) {
            return null;
        }
        $url = $this->media->publicUrl($portrait['mediaId']);

        return null === $url ? null : ['url' => $url, 'alt' => $portrait['alt']];
    }

    /**
     * L'identifiant de l'étude cède la place à son résumé public ; asOf est la
     * date du plus ancien de ses chiffres (null sans chiffre).
     *
     * @return array<string, mixed>|null
     */
    private function highlight(CaseStudyHighlight $block, \DateTimeImmutable $now): ?array
    {
        $caseStudy = $this->caseStudies->visibleSummary($block->caseStudyId, $now);
        if (!$caseStudy instanceof PublicCaseStudySummary) {
            return null;
        }
        $data = $block->toArray();
        unset($data['caseStudyId']);
        $data['caseStudy'] = [
            'slug' => $caseStudy->slug,
            'title' => $caseStudy->title,
            'summary' => $caseStudy->summary,
            'figures' => $caseStudy->figures,
            'asOf' => $this->oldestAsOf($caseStudy->figures),
            'cover' => $caseStudy->cover,
        ];

        return $data;
    }

    /**
     * @param list<PublicFigure> $figures
     */
    private function oldestAsOf(array $figures): ?string
    {
        // AAAA-MM-JJ : l'ordre alphabétique est l'ordre chronologique.
        return [] === $figures ? null : min(array_column($figures, 'asOf'));
    }

    /**
     * Chaque mission renvoie au slug de son étude si elle est visible, sinon à null.
     *
     * @return array<string, mixed>
     */
    private function references(References $block, \DateTimeImmutable $now): array
    {
        $items = array_map(fn(array $item): array => [
            'period' => $item['period'],
            'title' => $item['title'],
            'text' => $item['text'],
            'caseStudySlug' => null === $item['caseStudyId'] ? null : $this->caseStudies->visibleSummary($item['caseStudyId'], $now)?->slug,
        ], $block->items);

        return [...$block->toArray(), 'items' => $items];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function reviews(ReviewsSelection $block): ?array
    {
        $reviews = $this->reviews->selected($block->max);

        return [] === $reviews ? null : [...$block->toArray(), 'reviews' => $reviews];
    }
}
