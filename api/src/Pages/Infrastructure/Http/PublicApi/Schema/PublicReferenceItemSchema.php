<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Une mission passée.', required: ['period', 'title', 'text', 'caseStudySlug'])]
final class PublicReferenceItemSchema
{
    #[OA\Property(type: ['string', 'null'], maxLength: 40)]
    public ?string $period = null;

    #[OA\Property(maxLength: 80)]
    public string $title;

    #[OA\Property(maxLength: 300)]
    public string $text;

    #[OA\Property(description: 'Slug courant de l\'étude de cas citée si elle est visible, sinon null.', type: ['string', 'null'], example: 'plateforme-archilan')]
    public ?string $caseStudySlug = null;
}
