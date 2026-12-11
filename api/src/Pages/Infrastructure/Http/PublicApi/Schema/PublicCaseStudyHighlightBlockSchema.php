<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use App\Pages\Infrastructure\Http\Admin\Schema\Block\ChecklistPartsSchema;
use App\Shared\Infrastructure\Http\Schema\LinkSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(
    description: 'Étude de cas mise en avant, avec son résumé public. Sans titre ni introduction, le site reprend le titre et le résumé de l\'étude.',
    required: ['id', 'type', 'eyebrow', 'title', 'intro', 'quote', 'checklist', 'links', 'caseStudy'],
)]
final class PublicCaseStudyHighlightBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['case_study_highlight'])]
    public string $type;

    #[OA\Property(type: ['string', 'null'], maxLength: 40)]
    public ?string $eyebrow = null;

    #[OA\Property(type: ['string', 'null'], maxLength: 120)]
    public ?string $title = null;

    #[OA\Property(description: 'Markdown brut, rendu par le front.', type: ['string', 'null'], maxLength: 1000)]
    public ?string $intro = null;

    #[OA\Property(type: ['string', 'null'], maxLength: 300)]
    public ?string $quote = null;

    #[OA\Property(oneOf: [new OA\Schema(ref: new Model(type: ChecklistPartsSchema::class, name: 'ChecklistParts')), new OA\Schema(type: 'null')])]
    public ?ChecklistPartsSchema $checklist = null;

    /** @var list<LinkSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: LinkSchema::class, name: 'Link')), maxItems: 3)]
    public array $links;

    #[OA\Property(ref: new Model(type: PublicHighlightedCaseStudySchema::class, name: 'PublicHighlightedCaseStudy'))]
    public PublicHighlightedCaseStudySchema $caseStudy;
}
