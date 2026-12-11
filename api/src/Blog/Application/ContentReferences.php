<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\ArticleContent;
use App\Blog\Domain\ArticleRepository;
use App\Blog\Domain\CategoryNotFound;
use App\Blog\Domain\CategoryRepository;
use App\Blog\Domain\InvalidArticle;
use App\Blog\Domain\Slug;
use App\Shared\Application\MediaCatalog;
use App\Shared\Application\SiteImages;

/**
 * Règles qui dépassent l'agrégat article : slug libre, catégorie et image de
 * couverture existantes, images du corps envoyées dans l'admin. Seuls les
 * champs fournis sont vérifiés : un champ non modifié garde une valeur déjà
 * vérifiée (slug réservé par cet article, catégorie et média protégés par des
 * clés étrangères, corps déjà contrôlé).
 */
final readonly class ContentReferences
{
    public const string SLUG_TAKEN = 'Ce slug est déjà utilisé.';

    public function __construct(
        private ArticleRepository $articles,
        private CategoryRepository $categories,
        private MediaCatalog $media,
        private SiteImages $siteImages,
    ) {}

    /**
     * @param array<string, string|null> $fields          champs de contenu fournis
     * @param string|null                $exceptArticleId l'article modifié, dont les slugs ne comptent pas
     *
     * @return list<array{field: string, message: string}>
     */
    public function violations(array $fields, ?string $exceptArticleId): array
    {
        $violations = [];

        $slug = $fields['slug'] ?? null;
        if (null !== $slug && $this->slugTaken($slug, $exceptArticleId)) {
            $violations[] = ['field' => 'slug', 'message' => self::SLUG_TAKEN];
        }

        $categoryId = trim($fields['categoryId'] ?? '');
        if ('' !== $categoryId && !$this->categoryExists($categoryId)) {
            $violations[] = ['field' => 'categoryId', 'message' => 'Choisissez une catégorie.'];
        }

        $coverMediaId = trim($fields['coverMediaId'] ?? '');
        if ('' !== $coverMediaId && !$this->media->exists($coverMediaId)) {
            $violations[] = ['field' => 'coverMediaId', 'message' => 'Image introuvable.'];
        }

        $body = $fields['body'] ?? null;
        if (null !== $body) {
            $violations = [...$violations, ...$this->siteImages->violations('body', $body, ArticleContent::BODY_MAX)];
        }

        return $violations;
    }

    /**
     * Un slug mal formé n'est pas « pris » : le domaine signale son format.
     */
    private function slugTaken(string $slug, ?string $exceptArticleId): bool
    {
        try {
            return $this->articles->slugTaken(Slug::fromString($slug), $exceptArticleId);
        } catch (InvalidArticle) {
            return false;
        }
    }

    private function categoryExists(string $categoryId): bool
    {
        try {
            $this->categories->get($categoryId);

            return true;
        } catch (CategoryNotFound) {
            return false;
        }
    }
}
