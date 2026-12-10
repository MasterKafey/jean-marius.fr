<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Blog\Application\CategoryView.
 */
#[OA\Schema(description: 'Catégorie du blog.', required: ['id', 'name', 'slug', 'articleCount'])]
final class CategoryViewSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(example: 'Architecture', maxLength: 60)]
    public string $name;

    #[OA\Property(description: 'Déduit du nom à la création, puis fixe.', example: 'architecture')]
    public string $slug;

    #[OA\Property(description: 'Articles qui utilisent la catégorie, tout statut, en ligne ou par une révision en attente (comme le refus de suppression).', example: 4)]
    public int $articleCount;
}
