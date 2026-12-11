<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin\Schema;

use App\Shared\Domain\Revision\EditOutcome;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Résultat d\'une modification.', required: ['outcome', 'article'])]
final class EditArticleResultSchema
{
    #[OA\Property(description: 'applied : contenu en ligne modifié ; revision_saved : révision en attente de Jean ; unchanged : rien à enregistrer.')]
    public EditOutcome $outcome;

    #[OA\Property(ref: new Model(type: ArticleAdminViewSchema::class))]
    public ArticleAdminViewSchema $article;
}
