<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Étapes, numérotées ou non.', required: ['id', 'type', 'title', 'numbered', 'items'])]
final class StepsBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['steps'])]
    public string $type;

    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property]
    public bool $numbered;

    /** @var list<StepItemSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: StepItemSchema::class, name: 'StepItem')), maxItems: 6, minItems: 1)]
    public array $items;
}
