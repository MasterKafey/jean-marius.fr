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
 * Description OpenAPI de App\Pages\Application\PageContentView.
 */
#[OA\Schema(description: 'Contenu d\'une page (en ligne ou révision), dans la forme que "changes" accepte telle quelle.', required: ['seoTitle', 'description', 'blocks'])]
final class PageContentViewSchema
{
    #[OA\Property(description: 'Titre pour les moteurs de recherche.', type: ['string', 'null'], maxLength: 70)]
    public ?string $seoTitle = null;

    #[OA\Property(maxLength: 160)]
    public string $description;

    /** @var list<mixed> */
    #[OA\Property(
        description: 'Blocs, dans l\'ordre d\'affichage (30 au plus, l\'accroche en tête). Le champ type distingue les blocs.',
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
        maxItems: 30,
    )]
    public array $blocks;
}
