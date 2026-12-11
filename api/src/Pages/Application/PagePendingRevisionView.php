<?php

declare(strict_types=1);

namespace App\Pages\Application;

final readonly class PagePendingRevisionView
{
    /**
     * @param list<string> $changedFields seoTitle, description et blocks[<id>] qui diffèrent du contenu en ligne, par ordre alphabétique
     */
    public function __construct(
        public PageContentView $content,
        public string $authorRole,
        public string $createdAt,
        public array $changedFields,
    ) {}
}
