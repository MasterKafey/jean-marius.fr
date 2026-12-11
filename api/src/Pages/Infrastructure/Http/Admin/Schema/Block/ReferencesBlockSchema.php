<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Références : missions passées, chacune pouvant renvoyer à une étude de cas.', required: ['id', 'type', 'title', 'items', 'footnote'])]
final class ReferencesBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['references'])]
    public string $type;

    #[OA\Property(maxLength: 120)]
    public string $title;

    /** @var list<ReferenceItemSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: ReferenceItemSchema::class, name: 'ReferenceItem')), maxItems: 4, minItems: 1)]
    public array $items;

    #[OA\Property(type: ['string', 'null'], maxLength: 200)]
    public ?string $footnote = null;
}
