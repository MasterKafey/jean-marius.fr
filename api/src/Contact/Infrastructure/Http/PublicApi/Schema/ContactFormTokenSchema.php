<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Jeton du formulaire de contact, valable de 3 secondes à 2 heures après son émission.', required: ['token'])]
final class ContactFormTokenSchema
{
    #[OA\Property(description: '« <émission>.<signature> » : instant Unix signé en HMAC-SHA256, en base64url.', pattern: '^\d+\.[A-Za-z0-9_-]{43}$')]
    public string $token;
}
