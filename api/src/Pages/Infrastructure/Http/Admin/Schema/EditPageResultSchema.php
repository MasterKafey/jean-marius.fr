<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema;

use App\Shared\Domain\Revision\EditOutcome;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Résultat de la modification d\'une page.', required: ['outcome', 'page'])]
final class EditPageResultSchema
{
    #[OA\Property(description: 'applied : contenu en ligne modifié ; revision_saved : révision en attente de Jean ; unchanged : rien à enregistrer.')]
    public EditOutcome $outcome;

    #[OA\Property(ref: new Model(type: PageAdminViewSchema::class, name: 'PageAdminView'))]
    public PageAdminViewSchema $page;
}
