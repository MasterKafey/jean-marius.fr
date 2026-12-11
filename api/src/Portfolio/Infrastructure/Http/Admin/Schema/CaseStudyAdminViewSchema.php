<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use App\Shared\Domain\Publication\PublicationStatus;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Portfolio\Application\CaseStudyAdminView.
 */
#[OA\Schema(
    description: 'Étude de cas vue par l\'administration.',
    required: ['id', 'status', 'scheduled', 'version', 'content', 'pendingRevision', 'publishedAt', 'formerSlugs', 'createdAt', 'updatedAt'],
)]
final class CaseStudyAdminViewSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(description: 'Brouillon, En relecture, Publié (ou Programmé), Dépublié.')]
    public PublicationStatus $status;

    #[OA\Property(description: 'Publiée avec une date future : « Programmé », pas encore visible.')]
    public bool $scheduled;

    #[OA\Property(description: 'Version courante, à renvoyer avec toute écriture (verrou optimiste).', example: 3)]
    public int $version;

    #[OA\Property(ref: new Model(type: CaseStudyContentViewSchema::class, name: 'CaseStudyContentView'), description: 'Contenu en ligne.')]
    public CaseStudyContentViewSchema $content;

    #[OA\Property(
        description: 'Révision en attente, ou null.',
        oneOf: [new OA\Schema(ref: new Model(type: CaseStudyPendingRevisionViewSchema::class, name: 'CaseStudyPendingRevisionView')), new OA\Schema(type: 'null')],
    )]
    public ?CaseStudyPendingRevisionViewSchema $pendingRevision = null;

    #[OA\Property(description: 'Date de publication (ISO 8601, heure de Paris), null si jamais publiée.', type: ['string', 'null'], format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public ?string $publishedAt = null;

    /** @var list<string> */
    #[OA\Property(description: 'Anciens slugs, redirigés vers le slug courant (308).', type: 'array', items: new OA\Items(type: 'string'))]
    public array $formerSlugs;

    #[OA\Property(description: 'Création (ISO 8601, heure de Paris).', format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $createdAt;

    #[OA\Property(description: 'Dernier changement : contenu, statut ou révision (ISO 8601, heure de Paris).', format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $updatedAt;
}
