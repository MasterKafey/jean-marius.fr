<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Nom d\'une catégorie.', required: ['name'])]
final class CategoryNameRequestSchema
{
    #[OA\Property(example: 'Architecture', maxLength: 60)]
    public string $name;
}
