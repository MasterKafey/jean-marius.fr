<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Blog\Application\ArticleContentView.
 */
#[OA\Schema(
    description: 'Contenu d\'un article (en ligne ou révision).',
    required: ['title', 'seoTitle', 'slug', 'description', 'body', 'categoryId', 'coverMediaId', 'coverAlt', 'coverUrl'],
)]
final class ArticleContentViewSchema
{
    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property(description: 'Titre pour les moteurs de recherche, sinon le titre.', type: ['string', 'null'], maxLength: 70)]
    public ?string $seoTitle = null;

    #[OA\Property(pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$', example: 'industrialiser-le-code-assiste', maxLength: 100)]
    public string $slug;

    #[OA\Property(description: 'Vide possible tant que l\'article est un brouillon.', maxLength: 160)]
    public string $description;

    #[OA\Property(description: 'Corps en Markdown (HTML brut non interprété).', maxLength: 100000)]
    public string $body;

    #[OA\Property(type: ['string', 'null'], format: 'uuid')]
    public ?string $categoryId = null;

    #[OA\Property(description: 'Image de couverture (POST /api/admin/media).', type: ['string', 'null'], format: 'uuid')]
    public ?string $coverMediaId = null;

    #[OA\Property(description: 'Texte alternatif de la couverture.', type: ['string', 'null'], maxLength: 200)]
    public ?string $coverAlt = null;

    #[OA\Property(description: 'Chemin public de la couverture, servi par le front.', type: ['string', 'null'], example: '/media/0123456789abcdef0123456789abcdef.png')]
    public ?string $coverUrl = null;
}
