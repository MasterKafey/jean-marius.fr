<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use App\Shared\Infrastructure\Http\Schema\LinkSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(
    description: 'Accroche : premier bloc de la page, une seule fois.',
    required: ['id', 'type', 'eyebrow', 'title', 'lead', 'primaryCta', 'secondaryCta', 'portrait', 'bio'],
)]
final class PublicHeroBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['hero'])]
    public string $type;

    #[OA\Property(type: ['string', 'null'], maxLength: 80)]
    public ?string $eyebrow = null;

    #[OA\Property(maxLength: 160)]
    public string $title;

    #[OA\Property(maxLength: 400)]
    public string $lead;

    #[OA\Property(ref: new Model(type: LinkSchema::class, name: 'Link'))]
    public LinkSchema $primaryCta;

    #[OA\Property(oneOf: [new OA\Schema(ref: new Model(type: LinkSchema::class, name: 'Link')), new OA\Schema(type: 'null')])]
    public ?LinkSchema $secondaryCta = null;

    #[OA\Property(description: 'Portrait, ou null s\'il est absent ou si l\'image n\'existe plus.', oneOf: [new OA\Schema(ref: new Model(type: PublicPortraitSchema::class, name: 'PublicPortrait')), new OA\Schema(type: 'null')])]
    public ?PublicPortraitSchema $portrait = null;

    #[OA\Property(description: 'Markdown brut, rendu par le front.', type: ['string', 'null'], maxLength: 300)]
    public ?string $bio = null;
}
