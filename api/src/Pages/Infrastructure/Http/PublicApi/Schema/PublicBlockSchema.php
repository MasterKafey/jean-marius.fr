<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\PublicApi\Schema;

use App\Pages\Infrastructure\Http\Admin\Schema\Block\ChecklistBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\CtaBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\FaqBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\KeyFiguresBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\RichTextBlockSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\Block\StepsBlockSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Un bloc de page publique, discriminé par son champ type. Les blocs sans
 * référence ont la forme de l'administration ; les autres portent leurs
 * références résolues.
 */
#[OA\Schema(description: 'Bloc de page publique ; le champ type distingue les blocs.', discriminator: new OA\Discriminator(propertyName: 'type', mapping: [
    'hero' => '#/components/schemas/PublicHeroBlock',
    'rich_text' => '#/components/schemas/RichTextBlock',
    'steps' => '#/components/schemas/StepsBlock',
    'case_study_highlight' => '#/components/schemas/PublicCaseStudyHighlightBlock',
    'checklist' => '#/components/schemas/ChecklistBlock',
    'references' => '#/components/schemas/PublicReferencesBlock',
    'reviews' => '#/components/schemas/PublicReviewsBlock',
    'faq' => '#/components/schemas/FaqBlock',
    'cta' => '#/components/schemas/CtaBlock',
    'key_figures' => '#/components/schemas/KeyFiguresBlock',
]), oneOf: [
    new OA\Schema(ref: new Model(type: PublicHeroBlockSchema::class, name: 'PublicHeroBlock')),
    new OA\Schema(ref: new Model(type: RichTextBlockSchema::class, name: 'RichTextBlock')),
    new OA\Schema(ref: new Model(type: StepsBlockSchema::class, name: 'StepsBlock')),
    new OA\Schema(ref: new Model(type: PublicCaseStudyHighlightBlockSchema::class, name: 'PublicCaseStudyHighlightBlock')),
    new OA\Schema(ref: new Model(type: ChecklistBlockSchema::class, name: 'ChecklistBlock')),
    new OA\Schema(ref: new Model(type: PublicReferencesBlockSchema::class, name: 'PublicReferencesBlock')),
    new OA\Schema(ref: new Model(type: PublicReviewsBlockSchema::class, name: 'PublicReviewsBlock')),
    new OA\Schema(ref: new Model(type: FaqBlockSchema::class, name: 'FaqBlock')),
    new OA\Schema(ref: new Model(type: CtaBlockSchema::class, name: 'CtaBlock')),
    new OA\Schema(ref: new Model(type: KeyFiguresBlockSchema::class, name: 'KeyFiguresBlock')),
])]
final class PublicBlockSchema {}
