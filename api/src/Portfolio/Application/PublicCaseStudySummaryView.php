<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

/**
 * Étude de cas dans la liste publique : jamais d'identifiant, de version, de
 * statut, de révision en attente ni d'ancien slug.
 */
final readonly class PublicCaseStudySummaryView
{
    /**
     * @param list<string>                         $stack
     * @param array{url: string, alt: string}|null $cover chemin relatif servi par le front (/media/...)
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
    ) {}
}
