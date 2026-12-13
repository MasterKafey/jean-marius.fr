<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Pages\Application\PublicCaseStudySummary, avec asOf.
 */
#[OA\Schema(description: 'Étude de cas mise en avant, visible à l\'instant de la requête.', required: ['slug', 'title', 'summary', 'figures', 'asOf', 'cover'])]
final class PublicHighlightedCaseStudySchema
{
    #[OA\Property(description: 'Slug courant (GET /api/case-studies/{slug}).', pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$', example: 'plateforme-archilan', maxLength: 100)]
    public string $slug;

    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property(maxLength: 300)]
    public string $summary;

    /** @var list<PublicFigureSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: PublicFigureSchema::class, name: 'PublicFigure')), maxItems: 8)]
    public array $figures;

    #[OA\Property(description: 'Date du plus ancien chiffre (AAAA-MM-JJ), ou null sans chiffre.', type: ['string', 'null'], format: 'date', example: '2025-06-30')]
    public ?string $asOf = null;

    /** @var array{url: string, alt: string}|null */
    #[OA\Property(
        description: 'Image de couverture, ou null sans couverture.',
        oneOf: [new OA\Schema(ref: '#/components/schemas/PublicCaseStudyCover'), new OA\Schema(type: 'null')],
    )]
    public ?array $cover = null;
}
