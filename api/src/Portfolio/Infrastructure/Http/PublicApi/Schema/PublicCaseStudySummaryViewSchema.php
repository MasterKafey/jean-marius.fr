<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\PublicApi\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Portfolio\Application\PublicCaseStudySummaryView.
 */
#[OA\Schema(
    description: 'Étude de cas dans la liste publique.',
    required: ['slug', 'title', 'summary', 'client', 'period', 'role', 'stack', 'cover', 'publishedAt', 'updatedAt'],
)]
final class PublicCaseStudySummaryViewSchema
{
    #[OA\Property(pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$', example: 'plateforme-archilan', maxLength: 100)]
    public string $slug;

    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property(maxLength: 300)]
    public string $summary;

    #[OA\Property(type: ['string', 'null'], example: 'ArchiLAN', maxLength: 80)]
    public ?string $client = null;

    #[OA\Property(type: ['string', 'null'], example: '2024 – 2026', maxLength: 40)]
    public ?string $period = null;

    #[OA\Property(type: ['string', 'null'], example: 'Architecte', maxLength: 80)]
    public ?string $role = null;

    /** @var list<string> */
    #[OA\Property(type: 'array', items: new OA\Items(type: 'string', maxLength: 40), maxItems: 20)]
    public array $stack;

    #[OA\Property(
        description: 'Couverture, ou null.',
        oneOf: [new OA\Schema(ref: new Model(type: PublicCaseStudyCoverSchema::class, name: 'PublicCaseStudyCover')), new OA\Schema(type: 'null')],
    )]
    public ?PublicCaseStudyCoverSchema $cover = null;

    #[OA\Property(format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $publishedAt;

    #[OA\Property(description: 'Dernière modification du contenu.', format: 'date-time', example: '2026-12-11T09:30:00+01:00')]
    public string $updatedAt;
}
