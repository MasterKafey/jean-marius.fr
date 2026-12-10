<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(required: ['email', 'password'])]
final class LoginRequestSchema
{
    #[OA\Property(format: 'email')]
    public string $email;

    #[OA\Property(format: 'password')]
    public string $password;
}
