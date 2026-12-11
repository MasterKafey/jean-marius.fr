<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema;

use App\Shared\Domain\ActorRole;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Pages\Application\PagePendingRevisionView.
 */
#[OA\Schema(description: 'Révision en attente d\'une page : seul Jean la valide ou la rejette.', required: ['content', 'authorRole', 'createdAt', 'changedFields'])]
final class PagePendingRevisionViewSchema
{
    #[OA\Property(ref: new Model(type: PageContentViewSchema::class, name: 'PageContentView'), description: 'Contenu complet proposé.')]
    public PageContentViewSchema $content;

    #[OA\Property(description: 'Rôle de l\'auteur de la révision.')]
    public ActorRole $authorRole;

    #[OA\Property(description: 'Date de la révision (ISO 8601, heure de Paris).', format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $createdAt;

    /** @var list<string> */
    #[OA\Property(description: 'seoTitle, description et blocks[<id>] (bloc ajouté, retiré, modifié ou déplacé) qui diffèrent du contenu en ligne, par ordre alphabétique.', type: 'array', items: new OA\Items(type: 'string'), example: ['blocks[0190aaaa-0000-7000-8000-000000000000]', 'description'])]
    public array $changedFields;
}
