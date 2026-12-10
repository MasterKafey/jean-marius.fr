<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Blog\Application\PublicCover.
 */
#[OA\Schema(description: 'Image de couverture.', required: ['url', 'alt'])]
final class PublicCoverSchema
{
    #[OA\Property(description: 'Chemin relatif servi par le front.', example: '/media/0123456789abcdef0123456789abcdef.png')]
    public string $url;

    #[OA\Property(description: 'Texte alternatif.', maxLength: 200)]
    public string $alt;
}
