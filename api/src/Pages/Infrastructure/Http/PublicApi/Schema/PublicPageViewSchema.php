<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Pages\Application\PublicPageView.
 */
#[OA\Schema(description: 'Page fixe telle que le site l\'affiche : contenu en ligne, références résolues à l\'instant de la requête.', required: ['key', 'seoTitle', 'description', 'blocks'])]
final class PublicPageViewSchema
{
    #[OA\Property(enum: ['accueil', 'offre', 'a-propos', 'realisations', 'contact', 'mentions-legales'])]
    public string $key;

    #[OA\Property(description: 'Titre pour les moteurs de recherche, ou null.', type: ['string', 'null'], maxLength: 70)]
    public ?string $seoTitle = null;

    #[OA\Property(maxLength: 160)]
    public string $description;

    /** @var list<PublicBlockSchema> */
    #[OA\Property(
        description: 'Blocs, dans l\'ordre d\'affichage. Une mise en avant dont l\'étude n\'est pas visible et un bloc d\'avis sans avis sélectionné sont omis.',
        type: 'array',
        items: new OA\Items(ref: new Model(type: PublicBlockSchema::class, name: 'PublicBlock')),
    )]
    public array $blocks;
}
