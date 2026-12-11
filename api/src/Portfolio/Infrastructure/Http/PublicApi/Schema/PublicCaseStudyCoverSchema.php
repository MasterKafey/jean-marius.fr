<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Image de couverture d\'une étude de cas.', required: ['url', 'alt'])]
final class PublicCaseStudyCoverSchema
{
    #[OA\Property(description: 'Chemin relatif servi par le front.', example: '/media/0123456789abcdef0123456789abcdef.png')]
    public string $url;

    #[OA\Property(description: 'Texte alternatif.', maxLength: 200)]
    public string $alt;
}
