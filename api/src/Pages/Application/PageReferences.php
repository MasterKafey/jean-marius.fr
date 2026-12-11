<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\Block\Blocks;
use App\Pages\Domain\Block\CaseStudyHighlight;
use App\Pages\Domain\Block\Hero;
use App\Pages\Domain\Block\References;
use App\Shared\Application\MediaCatalog;
use App\Shared\Application\SiteImages;

/**
 * Règles des blocs qui dépassent l'agrégat page : études de cas citées et
 * portrait existants, images du Markdown envoyées dans l'admin. Une valeur
 * vide n'est pas vérifiée : le domaine signale déjà le champ obligatoire.
 */
final readonly class PageReferences
{
    public const string UNKNOWN_CASE_STUDY = 'Étude de cas introuvable.';
    public const string UNKNOWN_IMAGE = 'Image introuvable.';

    public function __construct(
        private CaseStudyCatalog $caseStudies,
        private MediaCatalog $media,
        private SiteImages $siteImages,
    ) {}

    /**
     * @return list<array{field: string, message: string}>
     */
    public function violations(Blocks $blocks): array
    {
        $violations = [];
        foreach ($blocks->items as $index => $block) {
            $path = \sprintf('blocks[%d]', $index);
            if ($block instanceof CaseStudyHighlight) {
                $violations = [...$violations, ...$this->caseStudy($path . '.caseStudyId', $block->caseStudyId)];
            }
            if ($block instanceof References) {
                foreach ($block->items as $itemIndex => $item) {
                    $violations = [...$violations, ...$this->caseStudy(\sprintf('%s.items[%d].caseStudyId', $path, $itemIndex), $item['caseStudyId'])];
                }
            }
            if ($block instanceof Hero && null !== $block->portrait && '' !== $block->portrait['mediaId'] && !$this->media->exists($block->portrait['mediaId'])) {
                $violations[] = ['field' => $path . '.portrait.mediaId', 'message' => self::UNKNOWN_IMAGE];
            }
        }
        foreach ($blocks->markdownFields() as $field) {
            $violations = [...$violations, ...$this->siteImages->violations($field['field'], $field['markdown'], $field['maxLength'])];
        }

        return $violations;
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    private function caseStudy(string $field, ?string $id): array
    {
        return null === $id || '' === $id || $this->caseStudies->exists($id) ? [] : [['field' => $field, 'message' => self::UNKNOWN_CASE_STUDY]];
    }
}
