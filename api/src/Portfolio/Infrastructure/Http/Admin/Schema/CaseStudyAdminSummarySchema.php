<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use App\Shared\Domain\Publication\PublicationStatus;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Portfolio\Application\CaseStudyAdminSummary.
 */
#[OA\Schema(
    description: 'Ligne de la liste des études de cas.',
    required: ['id', 'status', 'scheduled', 'title', 'slug', 'publishedAt', 'updatedAt', 'hasPendingRevision'],
)]
final class CaseStudyAdminSummarySchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property]
    public PublicationStatus $status;

    #[OA\Property(description: 'Publiée avec une date future : « Programmé ».')]
    public bool $scheduled;

    #[OA\Property(description: 'Titre en ligne.')]
    public string $title;

    #[OA\Property(description: 'Slug en ligne.')]
    public string $slug;

    #[OA\Property(type: ['string', 'null'], format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public ?string $publishedAt = null;

    #[OA\Property(format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $updatedAt;

    #[OA\Property(description: 'Une révision attend la validation de Jean.')]
    public bool $hasPendingRevision;
}
