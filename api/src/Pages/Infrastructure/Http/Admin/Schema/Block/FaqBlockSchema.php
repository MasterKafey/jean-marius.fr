<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Questions fréquentes.', required: ['id', 'type', 'title', 'items'])]
final class FaqBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['faq'])]
    public string $type;

    #[OA\Property(maxLength: 120)]
    public string $title;

    /** @var list<FaqItemSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: FaqItemSchema::class, name: 'FaqItem')), maxItems: 20, minItems: 1)]
    public array $items;
}
