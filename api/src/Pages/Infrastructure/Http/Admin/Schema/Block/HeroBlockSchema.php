<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use App\Shared\Infrastructure\Http\Schema\LinkSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(
    description: 'Accroche : premier bloc de la page, une seule fois.',
    required: ['id', 'type', 'eyebrow', 'title', 'lead', 'primaryCta', 'secondaryCta', 'portrait', 'bio'],
)]
final class HeroBlockSchema
{
    #[OA\Property(description: 'UUID du bloc, stable d\'une version à l\'autre.', format: 'uuid')]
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

    #[OA\Property(description: 'Portrait : image (POST /api/admin/media) et texte alternatif.', oneOf: [new OA\Schema(ref: new Model(type: PortraitSchema::class, name: 'Portrait')), new OA\Schema(type: 'null')])]
    public ?PortraitSchema $portrait = null;

    #[OA\Property(description: 'Markdown.', type: ['string', 'null'], maxLength: 300)]
    public ?string $bio = null;
}
