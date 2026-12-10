<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Erreurs de validation (422).', required: ['violations'])]
final class ViolationsSchema
{
    /** @var list<ViolationSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: ViolationSchema::class)))]
    public array $violations;
}
