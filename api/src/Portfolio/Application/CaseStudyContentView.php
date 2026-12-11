<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

/**
 * Contenu d'une étude de cas (en ligne ou révision), avec l'URL publique de la couverture.
 */
final readonly class CaseStudyContentView
{
    /**
     * @param list<string>                                                                                                          $stack
     * @param list<array{value: int|float|null, unit: ?string, approximate: bool, label: string, asOf: string, sourceUrl: ?string}> $figures
     * @param list<array{label: string, href: string}>                                                                              $links
     */
    public function __construct(
        public string $title,
        public ?string $seoTitle,
        public string $slug,
        public string $description,
        public ?string $client,
        public ?string $period,
        public ?string $role,
        public string $summary,
        public string $body,
        public array $stack,
        public array $figures,
        public ?string $coverMediaId,
        public ?string $coverAlt,
        public ?string $coverUrl,
        public array $links,
    ) {}
}
