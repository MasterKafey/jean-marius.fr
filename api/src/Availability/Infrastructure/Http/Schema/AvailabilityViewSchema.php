<?php

declare(strict_types=1);

namespace App\Availability\Infrastructure\Http\Schema;

use App\Availability\Domain\AvailabilityStatus;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Availability\Application\AvailabilityView (la couche Application reste sans dépendance de documentation).
 */
#[OA\Schema(
    description: 'Disponibilité courante.',
    required: ['status', 'effectiveStatus', 'availableFrom', 'message', 'updatedAt'],
)]
final class AvailabilityViewSchema
{
    #[OA\Property(description: 'Statut enregistré.', )]
    public AvailabilityStatus $status;

    #[OA\Property(description: 'Statut effectif à la date du jour (Europe/Paris) : un "available_from" échu devient "available".', )]
    public AvailabilityStatus $effectiveStatus;

    #[OA\Property(description: 'Date de reprise (AAAA-MM-JJ).', type: ['string', 'null'], format: 'date', example: '2027-01-05')]
    public ?string $availableFrom = null;

    #[OA\Property(description: 'Message facultatif.', type: ['string', 'null'], maxLength: 140)]
    public ?string $message = null;

    #[OA\Property(description: 'Dernière modification (ISO 8601).', format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $updatedAt;
}
