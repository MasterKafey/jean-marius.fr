<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Avis affichés : au plus max, parmi ceux que Jean a choisi d\'afficher.', required: ['id', 'type', 'title', 'max'])]
final class ReviewsBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['reviews'])]
    public string $type;

    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property(example: 3, maximum: 6, minimum: 1)]
    public int $max;
}
