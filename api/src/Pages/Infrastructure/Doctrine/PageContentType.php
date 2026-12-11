<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Doctrine;

use App\Pages\Domain\PageContent;
use App\Shared\Infrastructure\Doctrine\JsonbDocumentType;

/**
 * Contenu en ligne d'une page (référencement et blocs), en jsonb.
 *
 * @extends JsonbDocumentType<PageContent>
 */
final class PageContentType extends JsonbDocumentType
{
    public const string NAME = 'page_content';

    #[\Override]
    protected function className(): string
    {
        return PageContent::class;
    }

    #[\Override]
    protected function toArray(object $value): array
    {
        return $value->toArray();
    }

    #[\Override]
    protected function fromArray(array $data): PageContent
    {
        return PageContent::fromArray($data);
    }
}
