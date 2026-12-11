<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Portfolio\Domain\Figure.
 */
#[OA\Schema(description: 'Chiffre clé d\'une étude de cas.', required: ['value', 'unit', 'approximate', 'label', 'asOf', 'sourceUrl'])]
final class FigureSchema
{
    #[OA\Property(description: 'Nombre (2 décimales au plus, 1e12 au plus en valeur absolue), formaté par le front.', type: 'number', example: 86.8)]
    public float $value;

    #[OA\Property(type: ['string', 'null'], example: '%', maxLength: 8)]
    public ?string $unit = null;

    #[OA\Property(description: 'Valeur approchée : affichée précédée de « ≈ ».')]
    public bool $approximate;

    #[OA\Property(example: 'Couverture de tests', maxLength: 80)]
    public string $label;

    #[OA\Property(description: 'Date du chiffre, AAAA-MM-JJ, jamais dans le futur.', format: 'date', example: '2026-11-30')]
    public string $asOf;

    #[OA\Property(description: 'Source, adresse https://.', type: ['string', 'null'], maxLength: 500)]
    public ?string $sourceUrl = null;
}
