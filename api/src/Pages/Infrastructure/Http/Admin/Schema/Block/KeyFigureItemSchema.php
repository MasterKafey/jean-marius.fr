<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Un chiffre clé.', required: ['value', 'unit', 'label', 'approximate'])]
final class KeyFigureItemSchema
{
    #[OA\Property(description: 'Nombre (2 décimales au plus, 1e12 au plus en valeur absolue), formaté par le front.', type: 'number', example: 86.8)]
    public float $value;

    #[OA\Property(type: ['string', 'null'], example: '%', maxLength: 8)]
    public ?string $unit = null;

    #[OA\Property(maxLength: 80)]
    public string $label;

    #[OA\Property(description: 'Valeur approchée : affichée précédée de « ≈ ».')]
    public bool $approximate;
}
