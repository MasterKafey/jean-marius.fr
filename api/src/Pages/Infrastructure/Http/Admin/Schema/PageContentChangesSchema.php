<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema;

use App\Pages\Infrastructure\Http\Admin\Schema\Block\CaseStudyHighlightBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\ChecklistBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\CtaBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\FaqBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\HeroBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\KeyFiguresBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\ReferencesBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\ReviewsBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\RichTextBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\StepsBlockSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Champs modifiés : seuls les champs présents changent.
 */
#[OA\Schema(description: 'Champs de contenu modifiés (les autres sont conservés).')]
final class PageContentChangesSchema
{
    // "default: null" : sans lui, Nelmio marquerait la propriété obligatoire.
    #[OA\Property(description: 'null le retire.', type: ['string', 'null'], default: null, maxLength: 70)]
    public ?string $seoTitle = null;

    #[OA\Property(type: 'string', default: null, maxLength: 160)]
    public ?string $description = null;

    /** @var list<mixed>|null */
    #[OA\Property(
        description: 'Remplace toute la liste. Un bloc garde son id d\'une version à l\'autre ; un champ facultatif accepte null.',
        type: 'array',
        items: new OA\Items(oneOf: [
            new OA\Schema(ref: new Model(type: HeroBlockSchema::class, name: 'HeroBlock')),
            new OA\Schema(ref: new Model(type: RichTextBlockSchema::class, name: 'RichTextBlock')),
            new OA\Schema(ref: new Model(type: StepsBlockSchema::class, name: 'StepsBlock')),
            new OA\Schema(ref: new Model(type: CaseStudyHighlightBlockSchema::class, name: 'CaseStudyHighlightBlock')),
            new OA\Schema(ref: new Model(type: ChecklistBlockSchema::class, name: 'ChecklistBlock')),
            new OA\Schema(ref: new Model(type: ReferencesBlockSchema::class, name: 'ReferencesBlock')),
            new OA\Schema(ref: new Model(type: ReviewsBlockSchema::class, name: 'ReviewsBlock')),
            new OA\Schema(ref: new Model(type: FaqBlockSchema::class, name: 'FaqBlock')),
            new OA\Schema(ref: new Model(type: CtaBlockSchema::class, name: 'CtaBlock')),
            new OA\Schema(ref: new Model(type: KeyFiguresBlockSchema::class, name: 'KeyFiguresBlock')),
        ]),
        default: null,
        maxItems: 30,
    )]
    public ?array $blocks = null;
}
