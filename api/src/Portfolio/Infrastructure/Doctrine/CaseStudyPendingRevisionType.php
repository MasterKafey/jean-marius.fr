<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Doctrine;

use App\Portfolio\Domain\CaseStudyContent;
use App\Shared\Domain\Revision\RevisableContent;
use App\Shared\Infrastructure\Doctrine\PendingRevisionType;

/**
 * Révision en attente d'une étude de cas, en jsonb.
 *
 * @extends PendingRevisionType<CaseStudyContent>
 */
final class CaseStudyPendingRevisionType extends PendingRevisionType
{
    public const string NAME = 'case_study_pending_revision';

    #[\Override]
    protected function contentToArray(RevisableContent $content): array
    {
        return $content->toArray();
    }

    #[\Override]
    protected function contentFromArray(array $data): RevisableContent
    {
        return CaseStudyContent::fromArray($data);
    }
}
