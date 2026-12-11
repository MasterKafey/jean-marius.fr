<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Une étape.', required: ['label', 'title', 'text'])]
final class StepItemSchema
{
    #[OA\Property(type: ['string', 'null'], maxLength: 40)]
    public ?string $label = null;

    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property(maxLength: 400)]
    public string $text;
}
