<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Bande de chiffres clés.', required: ['id', 'type', 'eyebrow', 'title', 'items', 'footnote'])]
final class KeyFiguresBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['key_figures'])]
    public string $type;

    #[OA\Property(type: ['string', 'null'], maxLength: 40)]
    public ?string $eyebrow = null;

    #[OA\Property(type: ['string', 'null'], maxLength: 120)]
    public ?string $title = null;

    /** @var list<KeyFigureItemSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: KeyFigureItemSchema::class, name: 'KeyFigureItem')), maxItems: 6, minItems: 2)]
    public array $items;

    #[OA\Property(type: ['string', 'null'], maxLength: 200)]
    public ?string $footnote = null;
}
