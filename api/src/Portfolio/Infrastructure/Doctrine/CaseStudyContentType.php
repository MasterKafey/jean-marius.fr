<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Doctrine;

use App\Portfolio\Domain\CaseStudyContent;
use App\Shared\Infrastructure\Doctrine\JsonbDocumentType;

/**
 * Contenu en ligne d'une étude de cas, en jsonb. Son slug est recopié dans
 * la colonne slug par la base (voir CaseStudySlugColumn).
 *
 * @extends JsonbDocumentType<CaseStudyContent>
 */
final class CaseStudyContentType extends JsonbDocumentType
{
    public const string NAME = 'case_study_content';

    #[\Override]
    protected function className(): string
    {
        return CaseStudyContent::class;
    }

    #[\Override]
    protected function toArray(object $value): array
    {
        return $value->toArray();
    }

    #[\Override]
    protected function fromArray(array $data): CaseStudyContent
    {
        return CaseStudyContent::fromArray($data);
    }
}
