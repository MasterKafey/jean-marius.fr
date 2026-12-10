<?php

declare(strict_types=1);

namespace App\Settings\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Settings\Application\SettingsView.
 */
#[OA\Schema(description: 'Réglages du site.', required: ['agentCanPublish'])]
final class SettingsViewSchema
{
    #[OA\Property(description: "L'agent peut publier directement un article pas encore en ligne.")]
    public bool $agentCanPublish;
}
