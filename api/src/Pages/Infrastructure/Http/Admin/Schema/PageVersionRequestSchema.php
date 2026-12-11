<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Version de la page que le client a lue : la décision porte exactement sur cet état.', required: ['version'])]
final class PageVersionRequestSchema
{
    #[OA\Property(description: 'Version lue (409 si elle n\'est plus courante).', example: 3)]
    public int $version;
}
