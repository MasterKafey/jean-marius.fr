<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

/**
 * Étude de cas publique complète : le résumé, puis le référencement, le corps
 * Markdown, les chiffres et les liens.
 */
final readonly class PublicCaseStudyView
{
    /**
     * @param list<string>                                                                                                          $stack
     * @param array{url: string, alt: string}|null                                                                                  $cover
     * @param list<array{value: int|float|null, unit: ?string, approximate: bool, label: string, asOf: string, sourceUrl: ?string}> $figures
     * @param list<array{label: string, href: string}>                                                                              $links
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $summary,
        public ?string $client,
        public ?string $period,
        public ?string $role,
        public array $stack,
        public ?array $cover,
        public string $publishedAt,
        public string $updatedAt,
        public ?string $seoTitle,
        public string $description,
        public string $body,
        public array $figures,
        public array $links,
    ) {}
}
