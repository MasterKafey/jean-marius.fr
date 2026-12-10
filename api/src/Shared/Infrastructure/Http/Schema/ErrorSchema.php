<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Erreur applicative.', required: ['error'])]
final class ErrorSchema
{
    #[OA\Property(description: 'Code d\'erreur stable.', example: 'unauthorized', enum: ['invalid_request', 'invalid_credentials', 'too_many_attempts', 'unauthorized'])]
    public string $error;
}
