<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Jean propose une révision alors qu\'une autre attend déjà : il l\'approuve ou la refuse d\'abord.', required: ['error', 'message'])]
final class RevisionPendingErrorSchema
{
    #[OA\Property(description: 'Code d\'erreur stable.', example: 'revision_pending', enum: ['revision_pending'])]
    public string $error;

    #[OA\Property(description: 'Message à montrer tel quel.', example: 'Une révision est déjà en attente : approuvez-la ou refusez-la d\'abord.')]
    public string $message;
}
