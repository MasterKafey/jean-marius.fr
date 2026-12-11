<?php

declare(strict_types=1);

namespace App\Pages\Application;

/**
 * Page publique : le contenu en ligne seulement, jamais la révision en
 * attente, ni version ni date. Les blocs sont ceux de PublicBlocks.
 */
final readonly class PublicPageView
{
    /**
     * @param list<array<string, mixed>> $blocks
     */
    public function __construct(
        public string $key,
        public ?string $seoTitle,
        public string $description,
        public array $blocks,
    ) {}
}
