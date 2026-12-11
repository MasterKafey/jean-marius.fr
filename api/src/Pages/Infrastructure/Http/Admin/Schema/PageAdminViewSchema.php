<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema;

use App\Pages\Domain\PageKey;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Pages\Application\PageAdminView.
 */
#[OA\Schema(description: 'Page vue par l\'administration.', required: ['key', 'label', 'version', 'content', 'pendingRevision', 'updatedAt'])]
final class PageAdminViewSchema
{
    #[OA\Property]
    public PageKey $key;

    #[OA\Property(example: 'À propos')]
    public string $label;

    #[OA\Property(description: 'Version courante, à renvoyer avec toute écriture (verrou optimiste).', example: 3)]
    public int $version;

    #[OA\Property(ref: new Model(type: PageContentViewSchema::class, name: 'PageContentView'), description: 'Contenu en ligne.')]
    public PageContentViewSchema $content;

    #[OA\Property(
        description: 'Révision en attente, ou null.',
        oneOf: [new OA\Schema(ref: new Model(type: PagePendingRevisionViewSchema::class, name: 'PagePendingRevisionView')), new OA\Schema(type: 'null')],
    )]
    public ?PagePendingRevisionViewSchema $pendingRevision = null;

    #[OA\Property(description: 'Dernier changement : contenu ou révision (ISO 8601, heure de Paris).', format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $updatedAt;
}
