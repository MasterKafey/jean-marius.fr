<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use App\Shared\Infrastructure\Http\Schema\LinkSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Portfolio\Application\CaseStudyContentView.
 */
#[OA\Schema(
    description: 'Contenu d\'une étude de cas (en ligne ou révision).',
    required: ['title', 'seoTitle', 'slug', 'description', 'client', 'period', 'role', 'summary', 'body', 'stack', 'figures', 'coverMediaId', 'coverAlt', 'coverUrl', 'links'],
)]
final class CaseStudyContentViewSchema
{
    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property(description: 'Titre pour les moteurs de recherche, sinon le titre.', type: ['string', 'null'], maxLength: 70)]
    public ?string $seoTitle = null;

    #[OA\Property(pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$', example: 'plateforme-archilan', maxLength: 100)]
    public string $slug;

    #[OA\Property(description: 'Vide possible tant que l\'étude de cas est un brouillon.', maxLength: 160)]
    public string $description;

    #[OA\Property(type: ['string', 'null'], maxLength: 80)]
    public ?string $client = null;

    #[OA\Property(type: ['string', 'null'], maxLength: 40)]
    public ?string $period = null;

    #[OA\Property(type: ['string', 'null'], maxLength: 80)]
    public ?string $role = null;

    #[OA\Property(description: 'Vide possible tant que l\'étude de cas est un brouillon.', maxLength: 300)]
    public string $summary;

    #[OA\Property(description: 'Corps en Markdown (HTML brut non interprété).', maxLength: 100000)]
    public string $body;

    /** @var list<string> */
    #[OA\Property(type: 'array', items: new OA\Items(type: 'string', maxLength: 40), maxItems: 20)]
    public array $stack;

    /** @var list<FigureSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: FigureSchema::class, name: 'Figure')), maxItems: 8)]
    public array $figures;

    #[OA\Property(description: 'Image de couverture (POST /api/admin/media).', type: ['string', 'null'], format: 'uuid')]
    public ?string $coverMediaId = null;

    #[OA\Property(description: 'Texte alternatif de la couverture.', type: ['string', 'null'], maxLength: 200)]
    public ?string $coverAlt = null;

    #[OA\Property(description: 'Chemin public de la couverture, servi par le front.', type: ['string', 'null'], example: '/media/0123456789abcdef0123456789abcdef.png')]
    public ?string $coverUrl = null;

    /** @var list<LinkSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: LinkSchema::class, name: 'Link')), maxItems: 5)]
    public array $links;
}
