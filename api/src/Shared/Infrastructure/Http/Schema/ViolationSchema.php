<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(required: ['field', 'message'])]
final class ViolationSchema
{
    #[OA\Property(description: 'Champ fautif (liste des champs possibles dans la description de chaque réponse 422).', example: 'title')]
    public string $field;

    #[OA\Property(description: 'Message en français.')]
    public string $message;
}
