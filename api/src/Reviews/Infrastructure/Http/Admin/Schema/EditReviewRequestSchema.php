<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure\Http\Admin\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Modification d\'un avis client.', required: ['version', 'changes'])]
final class EditReviewRequestSchema
{
    #[OA\Property(description: 'Version lue par le client (409 si elle n\'est plus courante).', example: 2)]
    public int $version;

    #[OA\Property(ref: new Model(type: ReviewContentChangesSchema::class))]
    public ReviewContentChangesSchema $changes;
}
