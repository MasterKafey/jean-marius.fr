<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Portrait de l\'accroche.', required: ['url', 'alt'])]
final class PublicPortraitSchema
{
    #[OA\Property(description: 'Chemin relatif servi par le front.', example: '/media/0123456789abcdef0123456789abcdef.png')]
    public string $url;

    #[OA\Property(maxLength: 200)]
    public string $alt;
}
