<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Publication d\'une étude de cas.', required: ['version'])]
final class PublishCaseStudyRequestSchema
{
    #[OA\Property(description: 'Version lue (409 si elle n\'est plus courante).', example: 3)]
    public int $version;

    #[OA\Property(description: 'ISO 8601 avec décalage (secondes facultatives). Passée : antidatage ; future : programmation. Sans date : maintenant, ou la date de première publication.', type: ['string', 'null'], format: 'date-time', example: '2027-01-05T09:00:00+01:00', default: null)]
    public ?string $publishedAt = null;
}
