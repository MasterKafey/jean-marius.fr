<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

/**
 * Chiffre d'une étude de cas mise en avant : même forme que le schéma Figure
 * du module Portfolio, que ce module ne peut pas référencer (Deptrac).
 */
#[OA\Schema(description: 'Chiffre clé d\'une étude de cas mise en avant.', required: ['value', 'unit', 'approximate', 'label', 'asOf', 'sourceUrl'])]
final class PublicFigureSchema
{
    #[OA\Property(description: 'Nombre, formaté par le front.', type: 'number', example: 86.8)]
    public float $value;

    #[OA\Property(type: ['string', 'null'], example: '%', maxLength: 8)]
    public ?string $unit = null;

    #[OA\Property(description: 'Valeur approchée : affichée précédée de « ≈ ».')]
    public bool $approximate;

    #[OA\Property(example: 'Couverture de tests', maxLength: 80)]
    public string $label;

    #[OA\Property(description: 'Date du chiffre, AAAA-MM-JJ.', format: 'date', example: '2026-11-30')]
    public string $asOf;

    #[OA\Property(description: 'Source, adresse https://.', type: ['string', 'null'], maxLength: 500)]
    public ?string $sourceUrl = null;
}
