<?php

declare(strict_types=1);

namespace App\Media\Infrastructure\Http\Schema;

use OpenApi\Attributes as OA;

/**
 * Description OpenAPI du média renvoyé après un envoi.
 */
#[OA\Schema(description: 'Image téléversée.', required: ['id', 'url', 'width', 'height'])]
final class MediaViewSchema
{
    #[OA\Property(description: 'Identifiant du média (à utiliser comme coverMediaId d\'un article).', format: 'uuid')]
    public string $id;

    #[OA\Property(description: 'Chemin public de l\'image, servi par le front.', example: '/media/0123456789abcdef0123456789abcdef.png')]
    public string $url;

    #[OA\Property(description: 'Largeur en pixels.', example: 1200)]
    public int $width;

    #[OA\Property(description: 'Hauteur en pixels.', example: 630)]
    public int $height;
}
