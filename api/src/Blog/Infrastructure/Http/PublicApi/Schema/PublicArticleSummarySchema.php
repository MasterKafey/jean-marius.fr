<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\PublicApi\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Blog\Application\PublicArticleSummary.
 */
#[OA\Schema(
    description: 'Article dans la liste publique.',
    required: ['slug', 'title', 'description', 'category', 'cover', 'publishedAt', 'updatedAt'],
)]
final class PublicArticleSummarySchema
{
    #[OA\Property(pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$', example: 'industrialiser-le-code-assiste', maxLength: 100)]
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
}
