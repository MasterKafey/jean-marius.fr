<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http\Schema;

use App\Shared\Domain\ActorRole;
use OpenApi\Attributes as OA;

#[OA\Schema(required: ['token', 'expiresAt', 'role'])]
final class LoginResponseSchema
{
    #[OA\Property(description: 'Jeton porteur à envoyer dans Authorization: Bearer.')]
    public string $token;

    #[OA\Property(description: 'Expiration du jeton (null : sans expiration).', type: ['string', 'null'], format: 'date-time')]
    public ?string $expiresAt = null;

    #[OA\Property()]
    public ActorRole $role;
}
