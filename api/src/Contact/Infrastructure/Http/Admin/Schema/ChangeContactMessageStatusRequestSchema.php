<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Nouveau statut du message.', required: ['status'])]
final class ChangeContactMessageStatusRequestSchema
{
    #[OA\Property(enum: ['non_lu', 'lu', 'traite', 'indesirable'])]
    public string $status;
}
