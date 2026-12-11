<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Avis affichés : au plus max, parmi ceux que Jean a choisi d\'afficher, du plus récent au plus ancien. Omis sans avis.', required: ['id', 'type', 'title', 'max', 'reviews'])]
final class PublicReviewsBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['reviews'])]
    public string $type;

    #[OA\Property(maxLength: 120)]
    public string $title;

    #[OA\Property(example: 3, maximum: 6, minimum: 1)]
    public int $max;

    /** @var list<PublicReviewSchema> */
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: PublicReviewSchema::class, name: 'PublicReview')), maxItems: 6, minItems: 1)]
    public array $reviews;
}
