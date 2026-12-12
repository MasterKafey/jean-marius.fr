<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Envoi reçu. Même réponse pour un envoi écarté par le champ piège ou le jeton.', required: ['status'])]
final class ContactReceivedSchema
{
    #[OA\Property(enum: ['received'])]
    public string $status;
}
