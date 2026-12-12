<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\PublicApi\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Blog\Application\PublicArticleView.
 */
#[OA\Schema(
    description: 'Article public : le résumé, le titre SEO et le corps.',
    required: ['slug', 'title', 'description', 'category', 'cover', 'publishedAt', 'updatedAt', 'seoTitle', 'body'],
)]
final class PublicArticleViewSchema
{
    #[OA\Property(description: 'Toujours le slug courant, même si la requête utilisait un ancien slug.', pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$', example: 'industrialiser-le-code-assiste', maxLength: 100)]
    public string $slug;

    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property(maxLength: 160)]
    public string $description;

    #[OA\Property(ref: new Model(type: PublicCategoryRefSchema::class, name: 'PublicCategoryRef'))]
    public PublicCategoryRefSchema $category;

    #[OA\Property(
        description: 'Couverture, ou null.',
        oneOf: [new OA\Schema(ref: new Model(type: PublicCoverSchema::class, name: 'PublicCover')), new OA\Schema(type: 'null')],
    )]
    public ?PublicCoverSchema $cover = null;

    #[OA\Property(format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $publishedAt;

    #[OA\Property(description: 'Dernière modification du contenu.', format: 'date-time', example: '2026-12-11T09:30:00+01:00')]
    public string $updatedAt;

    #[OA\Property(description: 'Titre pour les moteurs de recherche, ou null.', type: ['string', 'null'], maxLength: 70)]
    public ?string $seoTitle = null;

    #[OA\Property(description: 'Corps en Markdown (HTML brut non interprété).', maxLength: 100000)]
    public string $body;
}
