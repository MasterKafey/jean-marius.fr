<?php

declare(strict_types=1);

namespace App\Pages\Application;

/**
 * Étude de cas telle qu'un bloc de page publique la met en avant : contenu en
 * ligne seulement, jamais la révision en attente.
 *
 * @phpstan-type PublicFigure array{value: int|float|null, unit: ?string, approximate: bool, label: string, asOf: string, sourceUrl: ?string}
 */
final readonly class PublicCaseStudySummary
{
    /**
     * @param list<PublicFigure>                   $figures
     * @param array{url: string, alt: string}|null $cover
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $summary,
        public array $figures,
        public ?array $cover,
    ) {}
}
