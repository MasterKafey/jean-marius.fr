<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Références : missions passées, chacune pouvant renvoyer à une étude de cas visible.', required: ['id', 'type', 'title', 'items', 'footnote'])]
final class PublicReferencesBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['references'])]
    public string $type;

    #[OA\Property(maxLength: 120)]
    public string $title;

    /** @var list<PublicReferenceItemSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: PublicReferenceItemSchema::class, name: 'PublicReferenceItem')), maxItems: 4, minItems: 1)]
    public array $items;

    #[OA\Property(type: ['string', 'null'], maxLength: 200)]
    public ?string $footnote = null;
}
