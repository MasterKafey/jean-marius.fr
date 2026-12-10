<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Blog\Application\PublicCategoryRef.
 */
#[OA\Schema(description: 'Catégorie d\'un article.', required: ['slug', 'name'])]
final class PublicCategoryRefSchema
{
    #[OA\Property(example: 'architecture')]
    public string $slug;

    #[OA\Property(example: 'Architecture')]
    public string $name;
}
