<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

/**
 * Champs modifiés : seuls les champs présents changent.
 */
#[OA\Schema(description: 'Champs de contenu modifiés (les autres sont conservés).')]
final class ArticleContentChangesSchema
{
    #[OA\Property(type: 'string', default: null, maxLength: 120)]
    public ?string $title = null;

    #[OA\Property(type: 'string', pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$', default: null, maxLength: 100)]
    public ?string $slug = null;

    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 70)]
    public ?string $seoTitle = null;

    #[OA\Property(type: 'string', default: null, maxLength: 160)]
    public ?string $description = null;

    #[OA\Property(type: 'string', default: null, maxLength: 100000)]
    public ?string $body = null;

    #[OA\Property(type: ['string', 'null'], format: 'uuid', default: null)]
    public ?string $categoryId = null;

    #[OA\Property(type: ['string', 'null'], format: 'uuid', default: null)]
    public ?string $coverMediaId = null;

    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 200)]
    public ?string $coverAlt = null;
}
