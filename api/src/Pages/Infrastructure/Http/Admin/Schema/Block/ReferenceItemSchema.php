<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Une mission passée.', required: ['period', 'title', 'text', 'caseStudyId'])]
final class ReferenceItemSchema
{
    #[OA\Property(type: ['string', 'null'], maxLength: 40)]
    public ?string $period = null;

    #[OA\Property(maxLength: 80)]
    public string $title;

    #[OA\Property(maxLength: 300)]
    public string $text;

    #[OA\Property(description: 'Étude de cas existante, quel que soit son statut.', type: ['string', 'null'], format: 'uuid')]
    public ?string $caseStudyId = null;
}
