<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use App\Shared\Infrastructure\Http\Schema\LinkSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Bandeau d\'appel à l\'action.', required: ['id', 'type', 'title', 'text', 'button', 'secondary', 'showAvailability'])]
final class CtaBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['cta'])]
    public string $type;

    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property(description: 'Markdown.', type: ['string', 'null'], maxLength: 600)]
    public ?string $text = null;

    #[OA\Property(ref: new Model(type: LinkSchema::class, name: 'Link'))]
    public LinkSchema $button;

    #[OA\Property(oneOf: [new OA\Schema(ref: new Model(type: LinkSchema::class, name: 'Link')), new OA\Schema(type: 'null')])]
    public ?LinkSchema $secondary = null;

    #[OA\Property(description: 'Affiche la disponibilité de Jean.')]
    public bool $showAvailability;
}
