<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin\Schema;

use App\Shared\Infrastructure\Http\Schema\LinkSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Champs modifiés : seuls les champs présents changent.
 */
#[OA\Schema(description: 'Champs de contenu modifiés (les autres sont conservés ; une liste est remplacée entière, null la vide).')]
final class CaseStudyContentChangesSchema
{
    #[OA\Property(type: 'string', default: null, maxLength: 120)]
    public ?string $title = null;

    #[OA\Property(type: 'string', pattern: '^[a-z0-9]+(?:-[a-z0-9]+)*$', default: null, maxLength: 100)]
    public ?string $slug = null;

    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 70)]
    public ?string $seoTitle = null;

    #[OA\Property(type: 'string', default: null, maxLength: 160)]
    public ?string $description = null;

    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 80)]
    public ?string $client = null;

    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 40)]
    public ?string $period = null;

    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 80)]
    public ?string $role = null;

    #[OA\Property(type: 'string', default: null, maxLength: 300)]
    public ?string $summary = null;

    #[OA\Property(type: 'string', default: null, maxLength: 100000)]
    public ?string $body = null;

    /** @var list<string>|null */
    #[OA\Property(type: ['array', 'null'], items: new OA\Items(type: 'string', maxLength: 40), default: null, maxItems: 20)]
    public ?array $stack = null;

    /** @var list<FigureSchema>|null */
    #[OA\Property(type: ['array', 'null'], items: new OA\Items(ref: new Model(type: FigureSchema::class, name: 'Figure')), default: null, maxItems: 8)]
    public ?array $figures = null;

    #[OA\Property(type: ['string', 'null'], format: 'uuid', default: null)]
    public ?string $coverMediaId = null;

    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 200)]
    public ?string $coverAlt = null;

    /** @var list<LinkSchema>|null */
    #[OA\Property(type: ['array', 'null'], items: new OA\Items(ref: new Model(type: LinkSchema::class, name: 'Link')), default: null, maxItems: 5)]
    public ?array $links = null;
}
