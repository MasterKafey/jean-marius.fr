<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Version de l\'avis que le client a lue : l\'affichage porte exactement sur cet état.', required: ['version'])]
final class ReviewVersionRequestSchema
{
    #[OA\Property(description: 'Version lue (409 si elle n\'est plus courante).', example: 2)]
    public int $version;
}
