<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Shared\Domain\Link.
 */
#[OA\Schema(description: 'Lien saisi dans un contenu.', required: ['label', 'href'])]
final class LinkSchema
{
    #[OA\Property(example: "Voir l'offre", maxLength: 40)]
    public string $label;

    #[OA\Property(description: 'Chemin du site (/… ou #…), adresse https:// ou mailto:.', example: '/offre', maxLength: 500)]
    public string $href;
}
