<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http\Schema;

use App\Shared\Domain\ActorRole;
use OpenApi\Attributes as OA;

#[OA\Schema(required: ['id', 'email', 'role'])]
final class CurrentUserSchema
{
    #[OA\Property(description: 'Identifiant du compte.')]
    public string $id;

    #[OA\Property(format: 'email')]
    public string $email;

    #[OA\Property()]
    public ActorRole $role;
}
