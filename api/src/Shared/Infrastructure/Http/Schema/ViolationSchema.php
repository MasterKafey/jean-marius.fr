<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(required: ['field', 'message'])]
final class ViolationSchema
{
    #[OA\Property(description: 'Champ fautif.', enum: ['status', 'availableFrom', 'message'])]
    public string $field;

    #[OA\Property(description: 'Message en français.')]
    public string $message;
}
