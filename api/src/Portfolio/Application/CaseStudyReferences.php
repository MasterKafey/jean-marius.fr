<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudyContent;
use App\Portfolio\Domain\CaseStudyRepository;
use App\Shared\Application\MediaCatalog;
use App\Shared\Application\SiteImages;
use App\Shared\Domain\InvalidSlug;
use App\Shared\Domain\Slug;

/**
 * Règles qui dépassent l'agrégat étude de cas : slug libre, image de
 * couverture existante, images du Markdown envoyées dans l'admin. Seuls les
 * champs fournis sont vérifiés : un champ non modifié garde une valeur déjà
 * vérifiée (slug réservé, média protégé par une clé étrangère, Markdown déjà
 * contrôlé).
 */
final readonly class CaseStudyReferences
{
    public const string SLUG_TAKEN = 'Ce slug est déjà utilisé.';
    public const string UNKNOWN_IMAGE = 'Image introuvable.';

    public function __construct(
        private CaseStudyRepository $caseStudies,
        private MediaCatalog $media,
        private SiteImages $siteImages,
    ) {}

    /**
     * @param array<string, mixed> $fields   champs de contenu fournis, déjà bien typés
     * @param CaseStudyContent     $content  contenu qui porte les champs fournis : ses textes Markdown fournis sont contrôlés
     * @param string|null          $exceptId l'étude de cas modifiée, dont les slugs ne comptent pas
     *
     * @return list<array{field: string, message: string}>
     */
    public function violations(array $fields, CaseStudyContent $content, ?string $exceptId): array
    {
        $violations = [];

        $slug = $fields['slug'] ?? null;
        if (\is_string($slug) && $this->slugTaken($slug, $exceptId)) {
            $violations[] = ['field' => 'slug', 'message' => self::SLUG_TAKEN];
        }

        $coverMediaId = $fields['coverMediaId'] ?? null;
        if (\is_string($coverMediaId) && '' !== trim($coverMediaId) && !$this->media->exists(trim($coverMediaId))) {
            $violations[] = ['field' => 'coverMediaId', 'message' => self::UNKNOWN_IMAGE];
        }

        foreach ($content->markdownFields() as $field) {
            if (\array_key_exists($field['field'], $fields)) {
                $violations = [...$violations, ...$this->siteImages->violations($field['field'], $field['markdown'], $field['maxLength'])];
            }
        }

        return $violations;
    }

    /**
     * Un slug mal formé n'est pas « pris » : le domaine signale son format.
     */
    private function slugTaken(string $slug, ?string $exceptId): bool
    {
        try {
            return $this->caseStudies->slugTaken(Slug::fromString($slug), $exceptId);
        } catch (InvalidSlug) {
            return false;
        }
    }
}
