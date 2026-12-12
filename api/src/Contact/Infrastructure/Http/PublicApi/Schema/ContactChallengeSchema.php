<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Défi ALTCHA (protocole v1 du widget « altcha »), valable 20 minutes : trouver n entre 0 et maxnumber tel que sha256(salt . n) = challenge.', required: ['algorithm', 'challenge', 'maxnumber', 'salt', 'signature'])]
final class ContactChallengeSchema
{
    #[OA\Property(enum: ['SHA-256'])]
    public string $algorithm;

    #[OA\Property(description: 'sha256(salt . n), en hexadécimal.', pattern: '^[0-9a-f]{64}$')]
    public string $challenge;

    #[OA\Property(description: 'Borne supérieure de n (difficulté).', example: 50000, minimum: 1)]
    public int $maxnumber;

    #[OA\Property(description: 'Aléa suivi de « ?expires=<instant Unix>& ».', example: '3f1c0e8a9b2d4c6e8f0a1b2c?expires=1797077400&')]
    public string $salt;

    #[OA\Property(description: 'HMAC-SHA256 du défi, en hexadécimal.', pattern: '^[0-9a-f]{64}$')]
    public string $signature;
}
