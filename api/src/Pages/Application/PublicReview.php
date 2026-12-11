<?php

declare(strict_types=1);

namespace App\Pages\Application;

/**
 * Avis client tel qu'une page publique l'affiche (bloc « avis »).
 */
final readonly class PublicReview
{
    /**
     * @param string $source plateforme : codeur, linkedin, malt, google ou autre
     */
    public function __construct(
        public string $text,
        public string $author,
        public ?string $authorRole,
        public string $source,
        public ?string $sourceUrl,
        public ?int $rating,
    ) {}
}
