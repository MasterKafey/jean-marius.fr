<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Liste de points d\'une étude de cas mise en avant.', required: ['title', 'items', 'footnote'])]
final class ChecklistPartsSchema
{
    #[OA\Property(maxLength: 80)]
    public string $title;

    /** @var list<string> */
    #[OA\Property(type: 'array', items: new OA\Items(type: 'string', maxLength: 120), maxItems: 8, minItems: 1)]
    public array $items;

    #[OA\Property(type: ['string', 'null'], maxLength: 200)]
    public ?string $footnote = null;
}
