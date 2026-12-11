<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Modification d\'une étude de cas.', required: ['version', 'changes'])]
final class EditCaseStudyRequestSchema
{
    #[OA\Property(description: 'Version lue par le client (409 si elle n\'est plus courante).', example: 3)]
    public int $version;

    #[OA\Property(ref: new Model(type: CaseStudyContentChangesSchema::class, name: 'CaseStudyContentChanges'))]
    public CaseStudyContentChangesSchema $changes;

    #[OA\Property(description: 'Étude de cas publiée : Jean propose sa modification comme révision. Celle de l\'agent l\'est toujours.', type: 'boolean', default: false)]
    public bool $asRevision = false;
}
