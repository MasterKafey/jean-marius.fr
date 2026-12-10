<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

/**
 * Contenu d'un nouvel article. Un brouillon peut être incomplet ; la
 * complétude est exigée à l'envoi en relecture et à la publication.
 */
#[OA\Schema(description: 'Contenu d\'un nouvel article.', required: ['title'])]
final class ArticleContentInputSchema
{
    #[OA\Property(maxLength: 120)]
    public string $title;

    // "default: null" : sans lui, Nelmio marquerait la propriété obligatoire.
    #[OA\Property(description: 'Facultatif : déduit du titre (suffixé -2, -3… s\'il est pris).', type: 'string', pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$', default: null, maxLength: 100)]
    public ?string $slug = null;

    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 70)]
    public ?string $seoTitle = null;

    #[OA\Property(type: 'string', default: null, maxLength: 160)]
    public ?string $description = null;

    #[OA\Property(description: 'Markdown.', type: 'string', default: null, maxLength: 100000)]
    public ?string $body = null;

    #[OA\Property(description: 'Catégorie existante.', type: ['string', 'null'], format: 'uuid', default: null)]
    public ?string $categoryId = null;

    #[OA\Property(description: 'Média existant (POST /api/admin/media).', type: ['string', 'null'], format: 'uuid', default: null)]
    public ?string $coverMediaId = null;

    #[OA\Property(description: 'Obligatoire pour publier si une couverture est choisie.', type: ['string', 'null'], default: null, maxLength: 200)]
    public ?string $coverAlt = null;
}
