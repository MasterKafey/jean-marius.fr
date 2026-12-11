<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Version de l\'étude de cas que le client a lue : l\'action porte exactement sur cet état.', required: ['version'])]
final class CaseStudyVersionRequestSchema
{
    #[OA\Property(description: 'Version lue (409 si elle n\'est plus courante).', example: 3)]
    public int $version;
}
