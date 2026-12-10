<?php

declare(strict_types=1);

namespace App\Settings\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Nouveaux réglages (réservé au compte de Jean).', required: ['agentCanPublish'])]
final class ChangeSettingsRequestSchema
{
    #[OA\Property(description: "Autorise l'agent à publier directement un article pas encore en ligne.")]
    public bool $agentCanPublish;
}
