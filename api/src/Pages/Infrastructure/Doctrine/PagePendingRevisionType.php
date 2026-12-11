<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Doctrine;

use App\Pages\Domain\PageContent;
use App\Shared\Domain\Revision\RevisableContent;
use App\Shared\Infrastructure\Doctrine\PendingRevisionType;

/**
 * Révision en attente d'une page, en jsonb.
 *
 * @extends PendingRevisionType<PageContent>
 */
final class PagePendingRevisionType extends PendingRevisionType
{
    public const string NAME = 'page_pending_revision';

    #[\Override]
    protected function contentToArray(RevisableContent $content): array
    {
        return $content->toArray();
    }

    #[\Override]
    protected function contentFromArray(array $data): RevisableContent
    {
        return PageContent::fromArray($data);
    }
}
