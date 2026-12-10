<?php

declare(strict_types=1);

namespace App\Availability\Infrastructure\Http\Schema;

use App\Availability\Domain\AvailabilityStatus;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Nouvelle disponibilité.', required: ['status'])]
final class ChangeAvailabilityRequestSchema
{
    #[OA\Property]
    public AvailabilityStatus $status;

    // "default: null" : sans lui, Nelmio marquerait la propriété obligatoire.
    #[OA\Property(description: 'Obligatoire et dans le futur pour "available_from" (AAAA-MM-JJ).', type: ['string', 'null'], format: 'date', example: '2027-01-05', default: null)]
    public ?string $availableFrom = null;

    #[OA\Property(description: 'Message facultatif, 140 caractères maximum.', type: ['string', 'null'], default: null, maxLength: 140)]
    public ?string $message = null;
}
