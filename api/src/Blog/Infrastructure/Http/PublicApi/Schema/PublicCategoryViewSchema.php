<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Blog\Application\PublicCategoryView.
 */
#[OA\Schema(description: 'Catégorie ayant au moins un article visible.', required: ['slug', 'name', 'articleCount'])]
final class PublicCategoryViewSchema
{
    #[OA\Property(example: 'architecture')]
    public string $slug;

    #[OA\Property(example: 'Architecture', maxLength: 60)]
    public string $name;

    #[OA\Property(description: 'Articles visibles à l\'instant de la requête (au moins 1).', example: 4, minimum: 1)]
    public int $articleCount;
}
