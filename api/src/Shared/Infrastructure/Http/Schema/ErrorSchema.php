<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Erreur applicative.', required: ['error'])]
final class ErrorSchema
{
    #[OA\Property(description: 'Code d\'erreur stable.', example: 'unauthorized', enum: ['invalid_request', 'unauthorized', 'forbidden', 'not_found', 'method_not_allowed', 'conflict', 'too_many_attempts', 'invalid_credentials'])]
    public string $error;
}
