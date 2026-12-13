<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

enum BlockType: string
{
    case Hero = 'hero';
    case RichText = 'rich_text';
    case Steps = 'steps';
    case CaseStudyHighlight = 'case_study_highlight';
    case Checklist = 'checklist';
    case References = 'references';
    case Reviews = 'reviews';
    case Faq = 'faq';
    case CallToAction = 'cta';
    case KeyFigures = 'key_figures';
}
