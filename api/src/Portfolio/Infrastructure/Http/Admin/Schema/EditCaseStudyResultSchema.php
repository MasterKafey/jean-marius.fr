<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use App\Shared\Domain\Revision\EditOutcome;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Résultat de la modification d\'une étude de cas.', required: ['outcome', 'caseStudy'])]
final class EditCaseStudyResultSchema
{
    #[OA\Property(description: 'applied : contenu en ligne modifié ; revision_saved : révision en attente de Jean ; unchanged : rien à enregistrer.')]
    public EditOutcome $outcome;

    #[OA\Property(ref: new Model(type: CaseStudyAdminViewSchema::class, name: 'CaseStudyAdminView'))]
    public CaseStudyAdminViewSchema $caseStudy;
}
