<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use App\Shared\Domain\ActorRole;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Portfolio\Application\CaseStudyPendingRevisionView.
 */
#[OA\Schema(description: 'Révision en attente d\'une étude de cas publiée : seul Jean la valide ou la rejette.', required: ['content', 'authorRole', 'createdAt', 'changedFields'])]
final class CaseStudyPendingRevisionViewSchema
{
    #[OA\Property(ref: new Model(type: CaseStudyContentViewSchema::class, name: 'CaseStudyContentView'), description: 'Contenu complet proposé.')]
    public CaseStudyContentViewSchema $content;

    #[OA\Property(description: 'Rôle de l\'auteur de la révision.')]
    public ActorRole $authorRole;

    #[OA\Property(description: 'Date de la révision (ISO 8601, heure de Paris).', format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $createdAt;

    /** @var list<string> */
    #[OA\Property(description: 'Champs qui diffèrent du contenu en ligne, par ordre alphabétique.', type: 'array', items: new OA\Items(type: 'string'), example: ['figures', 'title'])]
    public array $changedFields;
}
