<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema;

use App\Pages\Domain\PageKey;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Pages\Application\PageAdminSummary.
 */
#[OA\Schema(description: 'Ligne de la liste des pages.', required: ['key', 'label', 'updatedAt', 'hasPendingRevision'])]
final class PageAdminSummarySchema
{
    #[OA\Property]
    public PageKey $key;

    #[OA\Property(example: 'Accueil')]
    public string $label;

    #[OA\Property(format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $updatedAt;

    #[OA\Property(description: 'Une révision attend la validation de Jean.')]
    public bool $hasPendingRevision;
}
