<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Portrait de l\'accroche.', required: ['mediaId', 'alt'])]
final class PortraitSchema
{
    #[OA\Property(description: 'Média existant (POST /api/admin/media).', format: 'uuid')]
    public string $mediaId;

    #[OA\Property(maxLength: 200)]
    public string $alt;
}
